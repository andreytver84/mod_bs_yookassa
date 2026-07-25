<?php
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Session\Session;

$app = Factory::getApplication();
$wa  = $app->getDocument()->getWebAssetManager();

$wa->registerAndUseStyle('mod_bs_yookassa.css', 'modules/mod_bs_yookassa/assets/css/style.css');
$wa->registerAndUseScript('mod_bs_yookassa.js', 'modules/mod_bs_yookassa/assets/js/script.js', [], ['defer' => true]);

$input = $app->getInput();
$currentUrl = Uri::getInstance()->toString();

if ($input->get('yookassa_submit', 0, 'int') === 1) {
    // Защита от CSRF
    if (!Session::checkToken()) {
        $app->enqueueMessage(Text::_('MOD_BS_YOOKASSA_ERROR_INVALID_TOKEN'), 'error');
        $app->redirect($currentUrl);
    }

    $shopId    = trim($params->get('shop_id'));
    $secretKey = trim($params->get('secret_key'));
    
    $amountValue = (float) $input->get('amount', 0, 'float');
    $purpose     = $input->getString('purpose', $params->get('default_purpose', Text::_('MOD_BS_YOOKASSA_DEFAULT_PURPOSE_FALLBACK')));
    
    $productNameForMetadata = ''; 

    if ($params->get('enable_products', 0) == 1) {
        $selectedProductIndex = $input->get('selected_product', -1, 'int');
        $products = (array) $params->get('products_list', []);
        
        $productKeys = array_keys($products);
        if (isset($productKeys[$selectedProductIndex])) {
            $prod = $products[$productKeys[$selectedProductIndex]];
            $amountValue = (float) $prod->product_price;
            $productNameForMetadata = $prod->product_name; 
            
            if (empty(trim($input->getString('purpose', '')))) {
                $purpose = Text::sprintf('MOD_BS_YOOKASSA_PAYMENT_FOR_PRODUCT', $prod->product_name);
            }
        }
    }

    if ($amountValue <= 0) {
        $app->enqueueMessage(Text::_('MOD_BS_YOOKASSA_ERROR_ZERO_AMOUNT'), 'warning');
        $app->redirect($currentUrl);
    }

    $redirectUrl = $params->get('redirect_url', $currentUrl);
    if (empty(trim($redirectUrl))) {
        $redirectUrl = $currentUrl;
    }

    $idempotenceKey = uniqid('bs_yoo_', true);
    
    $metadata = [];
    $customerPhone = '';
    $customerFullName = '';

    if (!empty($productNameForMetadata)) {
        $metadata['Товар/Услуга'] = mb_substr($productNameForMetadata, 0, 512);
    }

    $customFields = (array) $params->get('custom_fields', []);
    foreach ($customFields as $field) {
        if (empty($field->field_name)) continue;
        
        $fieldName = 'custom_' . $field->field_name;
        // Используем getString для безопасной очистки вместо raw
        $fieldValue = trim($input->getString($fieldName, '')); 
        
        if ($fieldValue !== '') {
            $safeKey = mb_substr($field->field_name, 0, 32);
            $metadata[$safeKey] = mb_substr($fieldValue, 0, 512);

            $fNameLower = strtolower($field->field_name);

            if ($fNameLower === 'phone' || $field->field_type === 'phone') {
                $cleanPhone = preg_replace('/[^0-9]/', '', $fieldValue);
                if (strpos($cleanPhone, '8') === 0 && strlen($cleanPhone) === 11) {
                    $cleanPhone = '7' . substr($cleanPhone, 1);
                }
                if (strlen($cleanPhone) >= 4 && strlen($cleanPhone) <= 15) {
                    $customerPhone = $cleanPhone;
                }
            }

            if (in_array($fNameLower, ['name', 'fio', 'fullname', 'имя'])) {
                $customerFullName = $fieldValue;
            }
        }
    }

    $richDescription = trim($purpose);
    $extraInfo = [];
    
    if (!empty($productNameForMetadata) && mb_strpos($richDescription, $productNameForMetadata) === false) {
        $extraInfo[] = $productNameForMetadata;
    }
    if (!empty($customerFullName)) {
        $extraInfo[] = $customerFullName;
    }
    if (!empty($customerPhone)) {
        $extraInfo[] = $customerPhone;
    }

    if (!empty($extraInfo)) {
        $richDescription .= ' | ' . implode(', ', $extraInfo);
    }

    $finalDescription = mb_substr($richDescription, 0, 128);

    $payload = [
        'amount' => [
            'value' => number_format($amountValue, 2, '.', ''),
            'currency' => 'RUB'
        ],
        'capture' => true,
        'confirmation' => [
            'type' => 'redirect',
            'return_url' => $redirectUrl
        ],
        'description' => $finalDescription
    ];

    if (!empty($metadata)) {
        $payload['metadata'] = $metadata;
    }

    $sendReceipt = (int) $params->get('send_receipt', 0);
    
    if ($sendReceipt === 1) {
        $customerEmail = trim($input->getString('customer_email', ''));
        
        // Серверная валидация email
        if (!empty($customerEmail) && !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            $app->enqueueMessage('Указан некорректный формат Email.', 'warning');
            $app->redirect($currentUrl);
        }
        
        $customerData = [];
        if (!empty($customerEmail)) {
            $customerData['email'] = $customerEmail;
        }
        if (!empty($customerPhone)) {
            $customerData['phone'] = $customerPhone;
        }
        if (!empty($customerFullName)) {
            $customerData['full_name'] = mb_substr($customerFullName, 0, 256);
        }

        if (empty($customerData['email']) && empty($customerData['phone'])) {
            $app->enqueueMessage(Text::_('MOD_BS_YOOKASSA_ERROR_NO_EMAIL'), 'warning');
            $app->redirect($currentUrl);
        }

        $vatCode = (int) $params->get('vat_code', 1);
        $taxSystemCode = (int) $params->get('tax_system_code', 1);

        $payload['receipt'] = [
            'customer' => $customerData,
            'tax_system_code' => $taxSystemCode,
            'items' => [
                [
                    'description' => $finalDescription,
                    'quantity' => 1.0,
                    'amount' => [
                        'value' => number_format($amountValue, 2, '.', ''),
                        'currency' => 'RUB'
                    ],
                    'vat_code' => $vatCode,
                    'payment_mode' => 'full_prepayment',
                    'payment_subject' => 'commodity'
                ]
            ]
        ];
    }

    $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE);

    $ch = curl_init('https://api.yookassa.ru/v3/payments');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    // Строгая проверка SSL
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payloadJson);
    curl_setopt($ch, CURLOPT_USERPWD, $shopId . ':' . $secretKey);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Idempotence-Key: ' . $idempotenceKey
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $responseData = json_decode($response, true);

    if ($httpCode === 200 && isset($responseData['confirmation']['confirmation_url'])) {
        $app->redirect($responseData['confirmation']['confirmation_url']);
    } else {
        $errorDesc = isset($responseData['description']) ? $responseData['description'] : 'Неизвестная ошибка API';
        $errorCode = isset($responseData['code']) ? $responseData['code'] : 'unknown_code';
        $errorParam = isset($responseData['parameter']) ? $responseData['parameter'] : 'не указан';
        
        $fullErrorMsg = "Код: {$errorCode} | Ошибка: {$errorDesc} | Параметр: {$errorParam}";
        
        // В продакшене эту строку нужно держать закомментированной!
        // $app->enqueueMessage("ЮKassa RAW: " . htmlspecialchars($response), 'error');
        $app->enqueueMessage(Text::sprintf('MOD_BS_YOOKASSA_ERROR_PAYMENT', $fullErrorMsg), 'error');
        $app->redirect($currentUrl);
    }
}

require ModuleHelper::getLayoutPath('mod_bs_yookassa', $params->get('layout', 'default'));
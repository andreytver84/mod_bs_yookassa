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
    if (!Session::checkToken()) {
        $app->enqueueMessage(Text::_('MOD_BS_YOOKASSA_ERROR_INVALID_TOKEN'), 'error');
        $app->redirect($currentUrl);
    }

    $shopId    = trim($params->get('shop_id'));
    $secretKey = trim($params->get('secret_key'));
    
    $amountValue = (float) $input->get('amount', 0, 'float');
    $purpose     = $input->getString('purpose', $params->get('default_purpose', Text::_('MOD_BS_YOOKASSA_DEFAULT_PURPOSE_FALLBACK')));
    
    $productNameForMetadata = ''; // Переменная для сохранения названия выбранного товара

    if ($params->get('enable_products', 0) == 1) {
        $selectedProductIndex = $input->get('selected_product', -1, 'int');
        $products = (array) $params->get('products_list', []);
        
        $productKeys = array_keys($products);
        if (isset($productKeys[$selectedProductIndex])) {
            $prod = $products[$productKeys[$selectedProductIndex]];
            $amountValue = (float) $prod->product_price;
            $productNameForMetadata = $prod->product_name; // Сохраняем для передачи в ЮKassa
            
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
    
    // Переменные для чека и метаданных
    $metadata = [];
    $customerPhone = '';
    $customerFullName = '';

    // Добавляем название товара в метаданные (если товар был выбран)
    if (!empty($productNameForMetadata)) {
        $metadata['Товар/Услуга'] = mb_substr($productNameForMetadata, 0, 512);
    }

    // Сбор дополнительных полей
    $customFields = (array) $params->get('custom_fields', []);
    foreach ($customFields as $field) {
        if (empty($field->field_name)) continue;
        
        $fieldName = 'custom_' . $field->field_name;
        // Используем 'raw', чтобы избежать жесткой фильтрации Joomla
        $fieldValue = trim(strip_tags($input->get($fieldName, '', 'raw'))); 
        
        if ($fieldValue !== '') {
            $safeKey = mb_substr($field->field_name, 0, 32);
            $metadata[$safeKey] = mb_substr($fieldValue, 0, 512);

            $fNameLower = strtolower($field->field_name);

            // Обрабатываем телефон для чека
            if ($fNameLower === 'phone' || $field->field_type === 'phone') {
                // Оставляем только цифры
                $cleanPhone = preg_replace('/[^0-9]/', '', $fieldValue);
                // ЮKassa требует формат 79000000000. Если начинается с 8, меняем на 7
                if (strpos($cleanPhone, '8') === 0 && strlen($cleanPhone) === 11) {
                    $cleanPhone = '7' . substr($cleanPhone, 1);
                }
                // Проверяем длину по стандарту ITU-T E.164 (от 4 до 15 цифр)
                if (strlen($cleanPhone) >= 4 && strlen($cleanPhone) <= 15) {
                    $customerPhone = $cleanPhone;
                }
            }

            // Обрабатываем имя для чека
            if (in_array($fNameLower, ['name', 'fio', 'fullname', 'имя'])) {
                $customerFullName = $fieldValue;
            }
        }
    }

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
        'description' => mb_substr($purpose, 0, 128)
    ];

    if (!empty($metadata)) {
        $payload['metadata'] = $metadata;
    }

    $sendReceipt = (int) $params->get('send_receipt', 0);
    
    // Формирование чека по 54-ФЗ
    if ($sendReceipt === 1) {
        $customerEmail = trim($input->getString('customer_email', ''));
        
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
        
        $itemDesc = mb_substr(trim($purpose), 0, 128);
        if (empty($itemDesc)) {
            $itemDesc = 'Оплата на сайте';
        }

        $payload['receipt'] = [
            'customer' => $customerData,
            'tax_system_code' => $taxSystemCode,
            'items' => [
                [
                    'description' => $itemDesc,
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
        
        $app->enqueueMessage("ЮKassa RAW: " . htmlspecialchars($response), 'error');
        $app->enqueueMessage(Text::sprintf('MOD_BS_YOOKASSA_ERROR_PAYMENT', $fullErrorMsg), 'error');
        $app->redirect($currentUrl);
    }
}

require ModuleHelper::getLayoutPath('mod_bs_yookassa', $params->get('layout', 'default'));
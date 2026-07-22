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

    $shopId    = $params->get('shop_id');
    $secretKey = $params->get('secret_key');
    
    $amountValue = (float) $input->get('amount', 0, 'float');
    $purpose     = $input->getString('purpose', $params->get('default_purpose', Text::_('MOD_BS_YOOKASSA_DEFAULT_PURPOSE_FALLBACK')));
    
    if ($params->get('enable_products', 0) == 1) {
        $selectedProductIndex = $input->get('selected_product', -1, 'int');
        $products = (array) $params->get('products_list', []);
        
        $productKeys = array_keys($products);
        if (isset($productKeys[$selectedProductIndex])) {
            $prod = $products[$productKeys[$selectedProductIndex]];
            $amountValue = (float) $prod->product_price;
            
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

    // Формирование чека по 54-ФЗ
    if ($params->get('send_receipt', 0) == 1) {
        $customerEmail = $input->getString('customer_email', '');
        
        if (empty($customerEmail)) {
            $app->enqueueMessage(Text::_('MOD_BS_YOOKASSA_ERROR_NO_EMAIL'), 'warning');
            $app->redirect($currentUrl);
        }

        $vatCode = (int) $params->get('vat_code', 1);

        $payload['receipt'] = [
            'customer' => [
                'email' => $customerEmail
            ],
            'items' => [
                [
                    'description' => mb_substr($purpose, 0, 128),
                    'quantity' => '1.000',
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

    $payloadJson = json_encode($payload);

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
        $errorMsg = isset($responseData['description']) ? $responseData['description'] : Text::_('MOD_BS_YOOKASSA_ERROR_GATEWAY');
        $app->enqueueMessage(Text::sprintf('MOD_BS_YOOKASSA_ERROR_PAYMENT', $errorMsg), 'error');
        $app->redirect($currentUrl);
    }
}

require ModuleHelper::getLayoutPath('mod_bs_yookassa', $params->get('layout', 'default'));
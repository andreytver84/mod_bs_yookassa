<?php
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Helper\ModuleHelper;

$app = Factory::getApplication();
$input = $app->getInput();
$currentUrl = Uri::getInstance()->toString();

// Обработка отправки формы
if ($input->get('yookassa_submit', 0, 'int') === 1) {
    // Проверка CSRF токена
    if (!\Joomla\CMS\Session\Session::checkToken()) {
        $app->enqueueMessage('Неверный токен безопасности', 'error');
        $app->redirect($currentUrl);
    }

    $shopId = $params->get('shop_id');
    $secretKey = $params->get('secret_key');
    
    // Получаем сумму и назначение
    $amountValue = (float) $input->get('amount', 0, 'float');
    $purpose = $input->getString('purpose', $params->get('default_purpose', 'Оплата на сайте'));
    
    // Обработка товаров, если они включены
    if ($params->get('enable_products', 0) == 1) {
        $selectedProductIndex = $input->get('selected_product', -1, 'int');
        $products = (array) $params->get('products_list', []);
        
        // Массив объектов из subform имеет ключи вида 'row0', 'row1'...
        $productKeys = array_keys($products);
        if (isset($productKeys[$selectedProductIndex])) {
            $prod = $products[$productKeys[$selectedProductIndex]];
            $amountValue = (float) $prod->product_price;
            
            // Если назначение пустое, формируем динамически
            if (empty(trim($input->getString('purpose', '')))) {
                $purpose = 'Оплата за ' . $prod->product_name;
            }
        }
    }

    if ($amountValue <= 0) {
        $app->enqueueMessage('Сумма платежа должна быть больше нуля.', 'warning');
        $app->redirect($currentUrl);
    }

    // URL для возврата пользователя
    $redirectUrl = $params->get('redirect_url', $currentUrl);
    if (empty(trim($redirectUrl))) {
        $redirectUrl = $currentUrl;
    }

    // Подготовка данных для API ЮKassa
    $idempotenceKey = uniqid('yoo_', true);
    
    $payload = json_encode([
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
    ]);

    // Отправка запроса по API ЮKassa
    $ch = curl_init('https://api.yookassa.ru/v3/payments');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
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
        // Успешное создание платежа, редирект на оплату
        $app->redirect($responseData['confirmation']['confirmation_url']);
    } else {
        // Обработка ошибки
        $errorMsg = isset($responseData['description']) ? $responseData['description'] : 'Ошибка соединения с платежным шлюзом.';
        $app->enqueueMessage('Ошибка платежа: ' . $errorMsg, 'error');
        $app->redirect($currentUrl);
    }
}

// Подключение шаблона
require ModuleHelper::getLayoutPath('mod_bs_yookassa', $params->get('layout', 'default'));
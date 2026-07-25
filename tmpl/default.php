<?php
defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$defaultPurpose = $params->get('default_purpose', '');
$showPurpose    = $params->get('show_purpose', 0);
$enableProducts = $params->get('enable_products', 0);
$sendReceipt    = $params->get('send_receipt', 0);
$customFields   = (array) $params->get('custom_fields', []);
$productsList   = (array) $params->get('products_list', []);
$rulesText      = $params->get('rules_text', '');

$productLabelParam = $params->get('product_field_label', '');
$productLabel = empty(trim($productLabelParam)) ? Text::_('MOD_BS_YOOKASSA_FORM_PRODUCT_LABEL') : htmlspecialchars($productLabelParam);

HTMLHelper::_('behavior.core');
?>
<div class="mod-bs-yookassa">
    <form action="" method="post" class="bs-yookassa-form">
        <input type="hidden" name="yookassa_submit" value="1">
        <?php echo HTMLHelper::_('form.token'); ?>

        <?php if ($enableProducts == 1 && !empty($productsList)): ?>
            <div class="form-group mb-3">
                <label for="bs_yookassa_product" class="form-label"><?php echo $productLabel; ?></label>
                <select name="selected_product" id="bs_yookassa_product" class="form-select" required>
                    <option value="" disabled selected><?php echo Text::_('MOD_BS_YOOKASSA_FORM_SELECT_OPTION'); ?></option>
                    <?php $i = 0; foreach ($productsList as $prod): ?>
                        <option value="<?php echo $i; ?>" data-price="<?php echo (float)$prod->product_price; ?>" data-name="<?php echo htmlspecialchars($prod->product_name); ?>">
                            <?php echo htmlspecialchars($prod->product_name); ?> — <?php echo (float)$prod->product_price; ?> <?php echo Text::_('MOD_BS_YOOKASSA_CURRENCY'); ?>
                        </option>
                    <?php $i++; endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if ($showPurpose == 1): ?>
            <div class="form-group mb-3">
                <label for="bs_yookassa_purpose" class="form-label"><?php echo Text::_('MOD_BS_YOOKASSA_FORM_PURPOSE_LABEL'); ?></label>
                <input type="text" name="purpose" id="bs_yookassa_purpose" class="form-control" value="<?php echo htmlspecialchars($defaultPurpose); ?>">
            </div>
        <?php else: ?>
            <input type="hidden" name="purpose" id="bs_yookassa_purpose" value="<?php echo htmlspecialchars($defaultPurpose); ?>">
        <?php endif; ?>

        <?php if ($sendReceipt == 1): ?>
            <div class="form-group mb-3">
                <label for="bs_yookassa_email" class="form-label">
                    <?php echo Text::_('MOD_BS_YOOKASSA_FORM_EMAIL_LABEL'); ?> 
                    <span class="text-danger">*</span>
                </label>
                <input type="email" name="customer_email" id="bs_yookassa_email" class="form-control" required placeholder="example@mail.ru">
            </div>
        <?php endif; ?>

        <!-- Динамические поля перемещены выше суммы -->
        <?php foreach ($customFields as $field): ?>
            <?php 
                if (empty($field->field_name)) continue; 
                
                $isRequired = (isset($field->is_required) && (int) $field->is_required === 1);
                $type = htmlspecialchars($field->field_type);
                
                $placeholder = htmlspecialchars($field->field_placeholder ?? '');
                if ($isRequired && empty($field->field_label) && $placeholder !== '') {
                    $placeholder .= ' *';
                }
            ?>
            <div class="form-group mb-3">
                <?php if (!empty($field->field_label)): ?>
                    <label for="bs_yoo_<?php echo htmlspecialchars($field->field_name); ?>" class="form-label">
                        <?php echo htmlspecialchars($field->field_label); ?>
                        <?php if ($isRequired): ?>
                            <span class="text-danger">*</span>
                        <?php endif; ?>
                    </label>
                <?php endif; ?>
                
                <input type="<?php echo $type; ?>" 
                       name="custom_<?php echo htmlspecialchars($field->field_name); ?>" 
                       id="bs_yoo_<?php echo htmlspecialchars($field->field_name); ?>" 
                       class="form-control"
                       placeholder="<?php echo $placeholder; ?>"
                       <?php echo $isRequired ? 'required' : ''; ?>>
            </div>
        <?php endforeach; ?>

        <!-- Поле "Сумма оплаты" теперь располагается в самом конце -->
        <div class="form-group mb-3">
            <label for="bs_yookassa_amount" class="form-label">
                <?php echo Text::_('MOD_BS_YOOKASSA_FORM_AMOUNT_LABEL'); ?>
                <span class="text-danger">*</span>
            </label>
            <input type="number" step="0.01" min="1" name="amount" id="bs_yookassa_amount" class="form-control" required <?php echo ($enableProducts == 1) ? 'readonly' : ''; ?>>
        </div>

        <?php if (!empty($rulesText)): ?>
            <div class="bs-yookassa-rules mb-3">
                <small><?php echo $rulesText; ?></small>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <button type="submit" class="btn btn-primary w-100"><?php echo Text::_('MOD_BS_YOOKASSA_FORM_SUBMIT_BTN'); ?></button>
        </div>
    </form>
</div>
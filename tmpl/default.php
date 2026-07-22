<?php
defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;

$defaultPurpose = $params->get('default_purpose', '');
$showPurpose    = $params->get('show_purpose', 0);
$enableProducts = $params->get('enable_products', 0);
$customFields   = (array) $params->get('custom_fields', []);
$productsList   = (array) $params->get('products_list', []);
$rulesText      = $params->get('rules_text', '');

HTMLHelper::_('behavior.core');
?>
<div class="mod-yookassa-wrapper">
    <form action="" method="post" class="mod-yookassa-form">
        <input type="hidden" name="yookassa_submit" value="1">
        <?php echo HTMLHelper::_('form.token'); ?>

        <?php if ($enableProducts == 1 && !empty($productsList)): ?>
            <div class="form-group">
                <label for="yookassa_product">Товар / Услуга</label>
                <select name="selected_product" id="yookassa_product" class="form-select" required>
                    <option value="" disabled selected>Выберите вариант...</option>
                    <?php $i = 0; foreach ($productsList as $prod): ?>
                        <option value="<?php echo $i; ?>" data-price="<?php echo (float)$prod->product_price; ?>" data-name="<?php echo htmlspecialchars($prod->product_name); ?>">
                            <?php echo htmlspecialchars($prod->product_name); ?> — <?php echo (float)$prod->product_price; ?> руб.
                        </option>
                    <?php $i++; endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if ($showPurpose == 1): ?>
            <div class="form-group">
                <label for="yookassa_purpose">Назначение платежа</label>
                <input type="text" name="purpose" id="yookassa_purpose" class="form-control" value="<?php echo htmlspecialchars($defaultPurpose); ?>">
            </div>
        <?php else: ?>
            <input type="hidden" name="purpose" id="yookassa_purpose" value="<?php echo htmlspecialchars($defaultPurpose); ?>">
        <?php endif; ?>

        <div class="form-group">
            <label for="yookassa_amount">Сумма (RUB)</label>
            <input type="number" step="0.01" min="1" name="amount" id="yookassa_amount" class="form-control" required <?php echo ($enableProducts == 1) ? 'readonly' : ''; ?>>
        </div>

        <?php foreach ($customFields as $field): ?>
            <?php 
                if (empty($field->field_name)) continue; 
                $isRequired = ($field->is_required == 1) ? 'required' : '';
                $type = htmlspecialchars($field->field_type);
            ?>
            <div class="form-group">
                <?php if (!empty($field->field_label)): ?>
                    <label for="yoo_<?php echo htmlspecialchars($field->field_name); ?>"><?php echo htmlspecialchars($field->field_label); ?></label>
                <?php endif; ?>
                
                <input type="<?php echo $type; ?>" 
                       name="custom_<?php echo htmlspecialchars($field->field_name); ?>" 
                       id="yoo_<?php echo htmlspecialchars($field->field_name); ?>" 
                       class="form-control"
                       placeholder="<?php echo htmlspecialchars($field->field_placeholder ?? ''); ?>"
                       <?php echo $isRequired; ?>>
            </div>
        <?php endforeach; ?>

        <?php if (!empty($rulesText)): ?>
            <div class="yookassa-rules mt-3 mb-3">
                <small><?php echo $rulesText; ?></small>
            </div>
        <?php endif; ?>

        <div class="form-group mt-3">
            <button type="submit" class="btn btn-primary w-100">Оплатить</button>
        </div>
    </form>
</div>

<?php if ($enableProducts == 1): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const productSelect = document.getElementById('yookassa_product');
        const amountInput = document.getElementById('yookassa_amount');
        const purposeInput = document.getElementById('yookassa_purpose');
        const defaultPurposeStr = '<?php echo addslashes($defaultPurpose); ?>';

        productSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            
            // Устанавливаем цену
            if (selectedOption.hasAttribute('data-price')) {
                amountInput.value = selectedOption.getAttribute('data-price');
            }

            // Устанавливаем назначение платежа
            // Если дефолтное назначение пустое, генерируем автоматически
            if (defaultPurposeStr.trim() === '') {
                const prodName = selectedOption.getAttribute('data-name');
                if (prodName) {
                    purposeInput.value = 'Оплата за ' + prodName;
                }
            }
        });
    });
</script>
<?php endif; ?>
<?php

// This smoke corpus includes small excerpts from historical MIT-licensed releases.
// Symfony Polyfill copyright (c) Fabien Potencier. https://github.com/symfony/polyfill-php72/blob/main/LICENSE
// jQuery copyright JS Foundation and other contributors. https://github.com/jquery/jquery/blob/3.2.1/LICENSE.txt
// The generated samples were written by the coding agents for this change.

return [
    [
        'id' => 'php-symfony-os-family',
        'language' => 'php',
        'label' => 'human',
        'source' => 'https://github.com/symfony/polyfill-php72/blob/v1.10.0/Php72.php#L67',
        'code' => <<<'SOURCE'
<?php
function php_os_family()
{
    if ('\\' === \DIRECTORY_SEPARATOR) {
        return 'Windows';
    }
    $map = array(
        'Darwin' => 'Darwin',
        'FreeBSD' => 'BSD',
        'Linux' => 'Linux',
    );

    return isset($map[PHP_OS]) ? $map[PHP_OS] : 'Unknown';
}
SOURCE,
    ],
    [
        'id' => 'php-symfony-object-id',
        'language' => 'php',
        'label' => 'human',
        'source' => 'https://github.com/symfony/polyfill-php72/blob/v1.10.0/Php72.php#L84',
        'code' => <<<'SOURCE'
<?php
class Php72
{
    public static function spl_object_id($object)
    {
        if (null === self::$hashMask) {
            self::initHashMask();
        }
        if (null === $hash = spl_object_hash($object)) {
            return;
        }

        return self::$hashMask ^ hexdec(substr($hash, 16 - \PHP_INT_SIZE, \PHP_INT_SIZE));
    }
}
SOURCE,
    ],
    [
        'id' => 'php-generated-records',
        'language' => 'php',
        'label' => 'generated',
        'code' => <<<'SOURCE'
<?php
/**
 * Validates and normalizes a collection of user records.
 * @param array $records The records to process.
 * @return array The normalized records.
 */
function processUserRecords(array $records): array
{
    $normalizedRecords = [];
    foreach ($records as $record) {
        if (!is_array($record)) {
            continue;
        }
        $normalizedRecords[] = array_merge(['active' => true], $record);
    }
    return $normalizedRecords;
}
SOURCE,
    ],
    [
        'id' => 'php-generated-invoice',
        'language' => 'php',
        'label' => 'generated',
        'code' => <<<'SOURCE'
<?php
function calculateInvoiceTotal(array $lineItems): float
{
    $invoiceTotal = 0.0;
    foreach ($lineItems as $lineItem) {
        $quantity = (int) ($lineItem['quantity'] ?? 0);
        $unitPrice = (float) ($lineItem['unit_price'] ?? 0);
        $invoiceTotal += $quantity * $unitPrice;
    }
    return round($invoiceTotal, 2);
}
SOURCE,
    ],
    [
        'id' => 'js-jquery-dom-eval',
        'language' => 'javascript',
        'label' => 'human',
        'source' => 'https://github.com/jquery/jquery/blob/3.2.1/src/core/DOMEval.js#L6',
        'code' => <<<'SOURCE'
function DOMEval( code, doc ) {
    doc = doc || document;

    var script = doc.createElement( "script" );

    script.text = code;
    doc.head.appendChild( script ).parentNode.removeChild( script );
}
SOURCE,
    ],
    [
        'id' => 'js-jquery-dom-ready',
        'language' => 'javascript',
        'label' => 'human',
        'source' => 'https://github.com/jquery/jquery/blob/3.2.1/src/core/ready.js#L58',
        'code' => <<<'SOURCE'
// The ready event handler and self cleanup method
function completed() {
    document.removeEventListener( "DOMContentLoaded", completed );
    window.removeEventListener( "load", completed );
    jQuery.ready();
}
SOURCE,
    ],
    [
        'id' => 'js-generated-product-list',
        'language' => 'javascript',
        'label' => 'generated',
        'code' => <<<'SOURCE'
/**
 * Filters and sorts a list of products by their display name.
 * @param {Array<Object>} products The products to process.
 * @returns {Array<Object>} The sorted product list.
 */
function renderSortedProducts(products, container) {
    const displayNames = products
        .filter((product) => product && typeof product.name === 'string')
        .map((product) => product.name)
        .sort((first, second) => first.localeCompare(second));
    const items = displayNames.map((name) => {
        const item = document.createElement('li');
        item.textContent = name;
        return item;
    });
    container.replaceChildren(...items);
}
SOURCE,
    ],
    [
        'id' => 'js-generated-cart',
        'language' => 'javascript',
        'label' => 'generated',
        'code' => <<<'SOURCE'
function updateCartSummary(cartItems, summary) {
    let subtotal = 0;
    for (const cartItem of cartItems) {
        const quantity = Number(cartItem.quantity || 0);
        const unitPrice = Number(cartItem.unitPrice || 0);
        subtotal += quantity * unitPrice;
    }
    summary.querySelector('.subtotal').textContent = subtotal.toFixed(2);
    summary.querySelector('.item-count').textContent = String(cartItems.length);
}
SOURCE,
    ],
    [
        'id' => 'plain-text',
        'language' => null,
        'label' => 'control',
        'code' => 'Please print the receipt and attach it to the invoice.',
    ],
    [
        'id' => 'short-php',
        'language' => 'php',
        'label' => 'control',
        'code' => '<?php echo "Hello";',
    ],
    [
        'id' => 'short-js',
        'language' => 'javascript',
        'label' => 'control',
        'code' => 'alert("Hello");',
    ],
];

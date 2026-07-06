<?php
require_once __DIR__ . '/barcode128.php';

function generateBarcodeImage($text, $filepath)
{
    barcode($filepath, $text, 90);
}


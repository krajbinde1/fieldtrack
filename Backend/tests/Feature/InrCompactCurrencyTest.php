<?php

use App\Support\Inr;

it('formats compact dashboard amounts with Indian K, Lac, and Cr units', function (int|float|string $amount, string $expected) {
    expect(Inr::compact($amount))->toBe($expected);
})->with([
    'zero' => [0, '₹0'],
    'below thousand' => [885, '₹885'],
    'thousand boundary' => [1000, '₹1K'],
    'screenshot expenses' => [1385, '₹1.39K'],
    'sixteen thousand' => [16000, '₹16K'],
    'eighteen thousand' => [18000, '₹18K'],
    'twenty thousand' => [20000, '₹20K'],
    'twenty five thousand' => [25000, '₹25K'],
    'fractional thousands' => [25500, '₹25.5K'],
    'one lakh' => [100000, '₹1 Lac'],
    'one and a half lakh' => [150000, '₹1.5 Lac'],
    'fifteen point seven five lakh' => [1575000, '₹15.75 Lac'],
    'one crore' => [10000000, '₹1 Cr'],
    'two and a half crore' => [25000000, '₹2.5 Cr'],
    'rounds into thousands' => [999.6, '₹999.6'],
    'rounds across thousand unit' => [99950, '₹99.95K'],
    'rounds into lakh' => [99999, '₹1 Lac'],
    'rounds into crore' => [9999999, '₹1 Cr'],
    'negative compact' => [-16000, '-₹16K'],
    'fractional rupees' => ['885.50', '₹885.5'],
    'large crore' => [125000000, '₹12.5 Cr'],
]);

it('keeps exact Indian accounting amounts with two decimals', function (int|float|string $amount, string $expected) {
    expect(Inr::detailed($amount))->toBe($expected);
})->with([
    'zero' => [0, '₹0.00'],
    'whole' => [1385, '₹1,385.00'],
    'fraction' => [1385.5, '₹1,385.50'],
    'lakh' => [150000, '₹1,50,000.00'],
    'crore' => [10000000, '₹1,00,00,000.00'],
    'negative' => [-2500.25, '-₹2,500.25'],
]);

<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * Local stand-in for the Dutify API, for development and automated tests only.
 *
 *     php -S 0.0.0.0:8080 dev/mock-api/index.php
 *
 * Rates are fixed so that expected totals are easy to work out by hand:
 * duty 10% of goods, import tax 20% of goods + shipping, additional charges 5.00, handling 3.00.
 * Products whose title contains "Whisky" also get 15% excise.
 *
 * Keys: "test-key" works, "no-plan-key" has no API access, anything else is unknown.
 * Tests can POST {"status": 500} or {"sleep": 12} to /__control, and read /__requests.
 */
declare(strict_types=1);

$stateFile = sys_get_temp_dir() . '/dutify-mock-state.json';
$state = is_file($stateFile) ? json_decode((string)file_get_contents($stateFile), true) : [];
$state += ['control' => [], 'requests' => []];
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = json_decode((string)file_get_contents('php://input'), true);

$save = static function (array $state) use ($stateFile): void {
    file_put_contents($stateFile, json_encode($state), LOCK_EX);
};
$respond = static function (int $status, array $data): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo $data === [] ? '{}' : json_encode($data);
    exit;
};
$error = static function (int $status, string $message, ?string $attribute = null) use ($respond): void {
    $respond($status, ['data' => [
        ['id' => '1', 'type' => 'error', 'attributes' => ['attribute' => $attribute, 'message' => $message]],
    ]]);
};

if ($path === '/__control') {
    $save(['control' => (array)$body, 'requests' => []]);
    $respond(200, ['ok' => true]);
}
if ($path === '/__requests') {
    $respond(200, ['count' => count($state['requests']), 'requests' => $state['requests']]);
}

$key = $_SERVER['HTTP_X_API_KEY'] ?? '';
if ($key === 'no-plan-key') {
    $error(403, "Your plan doesn't include API access. Upgrade to a plan with API access at https://dutify.com/pricing.");
}
if ($key !== 'test-key') {
    $respond(401, []);
}

if (preg_match('#^/api/v1/countries/[A-Z]{2}$#', $path)) {
    $respond(200, ['data' => ['id' => '1', 'type' => 'country', 'attributes' => ['iso2' => substr($path, -2)]]]);
}
if ($path === '/api/v1/usage') {
    $used = count($state['requests']);
    $respond(200, ['data' => ['id' => 'x', 'type' => 'account_usage', 'attributes' => [
        'landed_cost' => ['used' => $used, 'allowance' => 1000, 'remaining' => 1000 - $used],
    ]]]);
}
if ($path !== '/api/v1/landed_cost_calculator' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $respond(404, []);
}

$state['requests'][] = ['body' => $body, 'query' => $_GET, 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''];
$save($state);

if (!empty($state['control']['sleep'])) {
    sleep((int)$state['control']['sleep']);
}
if (!empty($state['control']['status'])) {
    $error((int)$state['control']['status'], 'Simulated failure');
}

$data = $body['data'] ?? null;
if (!$data) {
    $error(422, 'Missing data parameter');
}
foreach (['export_country_code', 'import_country_code', 'input_currency_code'] as $field) {
    if (empty($data[$field])) {
        $error(422, "can't be blank", $field);
    }
}
if (empty($data['line_items'])) {
    $error(422, 'must not be empty', 'line_items');
}

$goods = 0.0;
$excise = 0.0;
$included = [];
foreach ($data['line_items'] as $i => $line) {
    if (!isset($line['quantity'], $line['unit_price']) || (int)$line['quantity'] < 1) {
        $error(422, 'must have quantity and unit price', 'line_items');
    }
    if (isset($line['origin_country_code']) && !preg_match('/^[A-Z]{2}$/', $line['origin_country_code'])) {
        $error(422, 'must have valid or supported origin country code in the ISO 3166 standard', 'line_items');
    }
    $value = (float)$line['unit_price'] * (int)$line['quantity'];
    $goods += $value;
    $excise += stripos($line['product_title'] ?? '', 'whisky') === false ? 0 : $value * 0.15;
    $included[] = [
        'id' => (string)(1000 + $i),
        'type' => 'landed_cost_result_item',
        'attributes' => [
            'product_title' => $line['product_title'] ?? null,
            'hs_code' => $line['product_classification_hs'] ?? '4202.92.' . str_pad((string)$i, 2, '0', STR_PAD_LEFT),
            'external_id' => $line['external_id'] ?? null,
            'item_quantity' => (int)$line['quantity'],
        ],
    ];
}

$shipping = (float)($data['shipping_cost'] ?? 0);
$money = static fn (float $value): string => number_format(round($value, 2), 2, '.', '');
$duty = round($goods * 0.10, 2);
$tax = round(($goods + $shipping) * 0.20, 2);

$respond(201, [
    'data' => [
        'id' => (string)(500000 + count($state['requests'])),
        'type' => 'landed_cost_result',
        'attributes' => [
            'currency_code' => $_GET['output_currency_code'] ?? 'USD',
            'shipping_total' => $money($shipping + 3),
            'duty_total' => $money($duty),
            'excise_total' => $money($excise),
            'handling_fee_total' => '3.0',
            'sales_tax_total' => $money($tax),
            'additional_tax_and_charges_total' => '5.0',
            'combined_duties_total' => $money($duty + $tax + $excise + 5),
        ],
    ],
    'included' => $included,
]);

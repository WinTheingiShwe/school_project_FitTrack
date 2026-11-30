<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/history_filter.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Use GET to download your history.');
}

$type = $_GET['type'] ?? '';
$month = recordHistoryMonth($_GET['month'] ?? '');
$exports = [
    'weight' => [
        'table' => 'daily_records', 'date' => 'record_date',
        'fields' => ['record_date', 'weight'],
        'headers' => ['Date', 'Weight (kg)'],
        'text' => [], 'where' => ' AND weight IS NOT NULL',
    ],
    'training' => [
        'table' => 'training_records', 'date' => 'training_date',
        'fields' => ['training_date', 'training', 'duration'],
        'headers' => ['Date', 'Training', 'Duration (minutes)'],
        'text' => ['training'], 'where' => '',
    ],
    'nutrition' => [
        'table' => 'nutrition_records', 'date' => 'nutrition_date',
        'fields' => ['nutrition_date', 'food_name', 'calories', 'protein', 'source', 'store'],
        'headers' => ['Date', 'Food', 'Calories (kcal)', 'Protein (g)', 'Source', 'Store'],
        'text' => ['food_name', 'source', 'store'], 'where' => '',
    ],
];
if (!is_string($type) || !isset($exports[$type]) || $month === null) {
    http_response_code(400);
    exit('Choose a valid history type and month.');
}

$export = $exports[$type];
$where = $export['where'];
$params = [':owner' => $userId];
if ($month !== '') {
    $start = new DateTimeImmutable($month . '-01');
    $where .= ' AND ' . $export['date'] . ' >= :start AND ' . $export['date'] . ' < :end';
    $params[':start'] = $start->format('Y-m-d');
    $params[':end'] = $start->modify('+1 month')->format('Y-m-d');
}
// All SQL identifiers come from the fixed export map, never request parameters.
$stmt = $pdo->prepare('SELECT ' . implode(', ', $export['fields']) . ' FROM ' . $export['table']
    . ' WHERE user_id = :owner' . $where . ' ORDER BY ' . $export['date'] . ' DESC, id DESC');
$stmt->execute($params);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="fittrack-' . $type . '-' . ($month ?: 'all-time') . '.csv"');
header('X-Content-Type-Options: nosniff');
$stream = fopen('php://output', 'wb');
fwrite($stream, "\xEF\xBB\xBF"); // Excel-compatible UTF-8, including Japanese names.
fputcsv($stream, $export['headers'], ',', '"', '');
while ($record = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $row = [];
    foreach ($export['fields'] as $field) {
        $value = $record[$field] === null ? '' : (string)$record[$field];
        // Keep user-entered names as spreadsheet text, not formulas.
        if (in_array($field, $export['text'], true) && preg_match('/^[\s\x{FEFF}]*[=+@-]/u', $value)) {
            $value = "'" . $value;
        }
        $row[] = $value;
    }
    fputcsv($stream, $row, ',', '"', '');
}
fclose($stream);
exit;

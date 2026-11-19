<?php
require_once __DIR__ . '/catalog_media.php';

function readCatalogCsv(string $path, string $store): array {
    if (!in_array($store, ['FamilyMart', 'LAWSON', '7-Eleven'], true)) throw new RuntimeException('Unknown store');
    $file = fopen($path, 'rb');
    if (!$file) throw new RuntimeException('Cannot read CSV');
    $result = [];
    try {
        $header = fgetcsv($file, 0, ',', '"', '');
        if (!$header) throw new RuntimeException('CSV is empty');
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        foreach (['Category', 'product_names', 'price', '熱量（kcal）', 'たんぱく質（g）', '脂質（g）', '炭水化物（g）', '食塩相当量（g）'] as $key) {
            if (!in_array($key, $header, true)) throw new RuntimeException('Missing CSV column: ' . $key);
        }
        $seen = [];
        $line = 1;
        while (($values = fgetcsv($file, 0, ',', '"', '')) !== false) {
            $line++;
            if ($values === [null]) continue;
            if (count($values) !== count($header)) throw new RuntimeException("Column count mismatch on row $line");
            $r = array_combine($header, $values);
            if (isset($r['store']) && $r['store'] !== $store) throw new RuntimeException("Store mismatch on row $line");
            $name = trim($r['product_names']);
            if ($name === '' || mb_strlen($name) > 200 || mb_strlen($r['Category']) > 100 || mb_strlen($r['price']) > 50) throw new RuntimeException("Invalid product text on row $line");
            $record = ['store'=>$store, 'category'=>$r['Category'], 'product_name'=>$name, 'price'=>$r['price'] ?: null];
            foreach (['calories'=>'熱量（kcal）','protein'=>'たんぱく質（g）','fat'=>'脂質（g）','carbohydrates'=>'炭水化物（g）','salt'=>'食塩相当量（g）'] as $key=>$column) {
                $value = trim($r[$column]);
                if ($value !== '' && (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $value) || (float)$value > 999999.99)) throw new RuntimeException("Invalid $key on row $line");
                $record[$key] = $value === '' ? null : $value;
            }
            foreach (['image_url','source_url'] as $key) {
                $value = trim($r[$key] ?? '');
                $record[$key] = $value === '' ? null : catalogUrl($value, $store, $key === 'image_url');
                if ($value !== '' && $record[$key] === null) throw new RuntimeException("Invalid $key on row $line");
            }
            $date = trim($r['retrieved_at'] ?? '');
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($date !== '' && (!$parsed || $parsed->format('Y-m-d') !== $date)) throw new RuntimeException("Invalid retrieved_at on row $line");
            $record['retrieved_at'] = $date ?: null;
            $record['serving_basis'] = trim($r['serving_basis'] ?? '') ?: null;
            $record['availability_note'] = trim($r['availability_note'] ?? '') ?: null;
            $identity = $record['source_url'] ?? $name;
            if (isset($seen[$identity])) throw new RuntimeException("Duplicate product on row $line");
            $seen[$identity] = true;
            $result[] = $record;
        }
    } finally { fclose($file); }
    if (!$result) throw new RuntimeException('No product rows');
    return $result;
}

// Caller owns the transaction, allowing dry runs and isolated integration tests.
function importCatalogRows(PDO $pdo, array $rows, bool $imagesOnly = false): array {
    $counts = ['inserted'=>0, 'updated'=>0, 'skipped'=>0];
    foreach ($rows as $row) {
        $find = $pdo->prepare('SELECT id FROM convenience_products WHERE store=:store AND source_url=:source_url');
        $find->execute(['store'=>$row['store'], 'source_url'=>$row['source_url']]);
        $id = $find->fetchColumn();
        if ($id === false) {
            $find = $pdo->prepare('SELECT id FROM convenience_products WHERE store=:store AND product_name=:product_name AND source_url IS NULL');
            $find->execute(['store'=>$row['store'], 'product_name'=>$row['product_name']]);
            $matches = $find->fetchAll(PDO::FETCH_COLUMN);
            if (count($matches) > 1) throw new RuntimeException('Ambiguous existing name: ' . $row['product_name']);
            $id = $matches[0] ?? false;
        }
        if ($imagesOnly && ($id === false || !$row['image_url'])) { $counts['skipped']++; continue; }
        $data = $imagesOnly ? array_intersect_key($row, array_flip(['image_url','source_url'])) : $row;
        if ($id !== false) {
            $sets = implode(', ', array_map(fn($key)=>"$key=:$key", array_keys($data)));
            $data['id'] = $id;
            $pdo->prepare("UPDATE convenience_products SET $sets WHERE id=:id")->execute($data);
            $counts['updated']++;
        } else {
            $keys = array_keys($data);
            $pdo->prepare('INSERT INTO convenience_products (' . implode(',', $keys) . ') VALUES (:' . implode(',:', $keys) . ')')->execute($data);
            $counts['inserted']++;
        }
    }
    return $counts;
}

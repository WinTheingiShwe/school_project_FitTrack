<?php
require_once __DIR__ . '/../includes/catalog_import.php';
$mediaRows = [];
foreach (['FamilyMart'=>'https://www.family.co.jp/content/dam/family/goods/demo.jpg', 'LAWSON'=>'https://www.lawson.co.jp/recommend/original/detail/img/demo.jpg', '7-Eleven'=>'https://img-afd.7api-01.dp1.sej.co.jp/item-image/demo.jpg'] as $store=>$image) {
    $source = ['FamilyMart'=>'https://www.family.co.jp/goods/demo.html','LAWSON'=>'https://www.lawson.co.jp/recommend/original/detail/demo.html','7-Eleven'=>'https://www.sej.co.jp/products/a/item/demo/'][$store];
    $mediaRows[] = ['store'=>$store,'category'=>'Demo','product_name'=>'Photo food '.$store,'price'=>'500円','calories'=>'500','protein'=>null,'fat'=>'0','carbohydrates'=>'20','salt'=>'1','image_url'=>$image,'source_url'=>$source,'retrieved_at'=>'2026-11-19','serving_basis'=>'1 package','availability_note'=>'Demo region <script>'];
}
$before = (int)$pdo->query('SELECT COUNT(*) FROM convenience_products')->fetchColumn();
$counts = importCatalogRows($pdo, $mediaRows);
checkAuth($counts['inserted'] === 3, 'Importer inserts all three chains');
$counts = importCatalogRows($pdo, $mediaRows);
checkAuth($counts['updated'] === 3 && (int)$pdo->query('SELECT COUNT(*) FROM convenience_products')->fetchColumn() === $before+3, 'Repeated import updates without duplicates');
$variant=$mediaRows[1];
$variant['source_url']='https://www.lawson.co.jp/recommend/original/detail/regional-variant.html';
checkAuth(importCatalogRows($pdo, [$variant])['inserted'] === 1, 'Same-name products with distinct official URLs remain separate');
$pdo->exec("INSERT INTO convenience_products (store,product_name,calories,image_url,source_url) VALUES ('LAWSON','Unsafe image',100,'javascript:alert(1)','https://www.lawson.co.jp.attacker.example/item'),('LAWSON','Above 500',500.01,NULL,NULL)");
foreach ($mediaRows as $row) {
    $page = requestAuth('/pages/convenience_store.php?store='.rawurlencode($row['store']).'&calorie_limit=500', $accounts['one']);
    checkAuth($page['status'] === 200, 'Photo catalog renders for '.$row['store']);
    checkAuth(str_contains($page['body'], 'src="'.$row['image_url'].'"'), 'Official photo in search results');
    checkAuth(str_contains($page['body'], 'alt="'.$row['product_name'].'"'), 'Photo has product name alternative');
    checkAuth(str_contains($page['body'], 'href="'.$row['source_url'].'"'), 'Source link renders');
    checkAuth(str_contains($page['body'], 'Demo region &lt;script&gt;'), 'Availability notes escaped');
    checkAuth(!str_contains($page['body'], 'javascript:alert') && !str_contains($page['body'], 'attacker.example') && !str_contains($page['body'], 'Above 500'), 'Unsafe URLs and over-limit products excluded');
    checkAuth(str_contains($page['body'], 'Photo unavailable') && str_contains($page['body'], 'this.previousElementSibling.hidden=false'), 'Missing and failed images have fallback');
}
$photoPage=requestAuth('/pages/convenience_store.php?store=LAWSON&calorie_limit=500&with_photo=1', $accounts['one']);
checkAuth(str_contains($photoPage['body'], 'Photo food LAWSON') && !str_contains($photoPage['body'], 'Unsafe image') && !str_contains($photoPage['body'], 'Other store food'), 'Photo filter includes only approved image URLs');
checkAuth(!str_contains($photoPage['body'], 'name="with_photo"'), 'Photo checkbox removed');
$photoEmpty=requestAuth('/pages/convenience_store.php?store=LAWSON&calorie_limit=300&with_photo=1', $accounts['one']);
checkAuth(str_contains($photoEmpty['body'], 'No products found') && !str_contains($photoEmpty['body'], 'turn off the photo filter'), 'Empty photo search explains how to see more products');
$malformed=requestAuth('/pages/convenience_store.php?store=LAWSON&calorie_limit=500&with_photo[]=1', $accounts['one']);
checkAuth($malformed['status']===200, 'Malformed photo filter handled');
// FamilyMart always shows sourced photos, independent of the legacy checkbox URL.
$pdo->exec("INSERT INTO convenience_products (store,product_name,calories,image_url,source_url) VALUES ('FamilyMart','Unverified family image',100,'https://www.family.co.jp/content/dam/family/goods/demo.jpg',NULL),('FamilyMart','Family missing photo',100,NULL,'https://www.family.co.jp/goods/demo2.html')");
foreach (['','&with_photo=0','&with_photo=1'] as $legacyPhotoQuery) {
    $familyPage=requestAuth('/pages/convenience_store.php?store=FamilyMart&calorie_limit=500'.$legacyPhotoQuery, $accounts['one']);
    checkAuth(str_contains($familyPage['body'],'Photo food FamilyMart') && !str_contains($familyPage['body'],'Unverified family image') && !str_contains($familyPage['body'],'Family missing photo'), 'FamilyMart requires official photo and source');
    checkAuth(!str_contains($familyPage['body'],'name="with_photo"') && !str_contains($familyPage['body'],'Photos available only'), 'FamilyMart has no photo checkbox');
}
$familyEmpty=requestAuth('/pages/convenience_store.php?store=FamilyMart&calorie_limit=300', $accounts['one']);
checkAuth(!str_contains($familyEmpty['body'],'turn off the photo filter'), 'FamilyMart never suggests a removed photo filter');
foreach (['LAWSON'=>'www.lawson.co.jp','7-Eleven'=>'www.sej.co.jp'] as $chain=>$host) {
    $stmt=$pdo->prepare('INSERT INTO convenience_products (store,product_name,calories,image_url,source_url) VALUES (:store,:name,100,:image,:source)');
    $stmt->execute([':store'=>$chain,':name'=>'No source '.$chain,':image'=>'https://'.$host.'/demo.jpg',':source'=>null]);
    $stmt->execute([':store'=>$chain,':name'=>'No photo '.$chain,':image'=>null,':source'=>'https://'.$host.'/no-photo.html']);
    foreach (['','&with_photo=0','&with_photo=1','&with_photo[]=1'] as $legacy) {
        $response=requestAuth('/pages/convenience_store.php?store='.rawurlencode($chain).'&calorie_limit=500'.$legacy,$accounts['one']);
        checkAuth(str_contains($response['body'],'Photo food '.$chain) && !str_contains($response['body'],'No source '.$chain) && !str_contains($response['body'],'No photo '.$chain),'Every chain requires photo and source even with old query');
        checkAuth(!str_contains($response['body'],'name="with_photo"') && !str_contains($response['body'],'Photos available only'),'Every chain removes checkbox');
    }
}
$original = $pdo->query('SELECT * FROM convenience_products WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$existing = $mediaRows[0];
$existing['product_name']=$original['product_name'];
$existing['source_url']='https://www.family.co.jp/goods/existing.html';
importCatalogRows($pdo, [$existing], true);
$after = $pdo->query('SELECT * FROM convenience_products WHERE id=1')->fetch(PDO::FETCH_ASSOC);
checkAuth($after['calories'] === $original['calories'] && $after['price'] === $original['price'] && $after['image_url'] === $existing['image_url'], 'FamilyMart image enrichment preserves nutrients and product ID');
checkAuth((int)$pdo->query("SELECT product_id FROM nutrition_records WHERE product_id=1 LIMIT 1")->fetchColumn() === 1, 'Existing meal link preserved');
$csv=tempnam(sys_get_temp_dir(),'fittrack-csv-');
try {
    file_put_contents($csv, "\xEF\xBB\xBFCategory,product_names,price,熱量（kcal）,たんぱく質（g）,脂質（g）,炭水化物（g）,食塩相当量（g）\nTest,CSV demo,100円,0,,0,1,0\n");
    $parsed=readCatalogCsv($csv,'LAWSON');
    checkAuth($parsed[0]['calories']==='0' && $parsed[0]['protein']===null, 'BOM CSV keeps zero and missing values distinct');
    file_put_contents($csv, str_replace(',0,,0,1,0',',-1,,0,1,0',file_get_contents($csv)));
    $rejected=false;
    try {readCatalogCsv($csv,'LAWSON');} catch (RuntimeException $e) {$rejected=true;}
    checkAuth($rejected, 'Invalid CSV values rejected before mutation');
} finally {unlink($csv);}
// Optional preview uses the same real catalog CSVs in the disposable schema only.
$preview = getenv('FITTRACK_CATALOG_PREVIEW_DIR');
$csvDir = getenv('FITTRACK_CATALOG_CSV_DIR');
if ($preview && $csvDir && is_dir($preview)) {
    $pdo->exec('DELETE FROM convenience_products');
    foreach (['lawson'=>'LAWSON','seven_eleven'=>'7-Eleven','familymart_photo_matches'=>'FamilyMart'] as $file=>$store) {
        importCatalogRows($pdo, readCatalogCsv($csvDir.'/'.$file.'.csv', $store));
        $page=requestAuth('/pages/convenience_store.php?store='.rawurlencode($store).'&calorie_limit=500', $accounts['one']);
        checkAuth($page['status']===200, 'Real catalog preview renders');
        file_put_contents($preview.'/'.$file.'.html', str_replace('../public/','/public/',$page['body']));
    }
    if (is_file($csvDir.'/familymart_official.csv')) {
        importCatalogRows($pdo, readCatalogCsv($csvDir.'/familymart_official.csv', 'FamilyMart'));
        $page=requestAuth('/pages/convenience_store.php?store=FamilyMart&calorie_limit=600&with_photo=1', $accounts['one']);
        checkAuth($page['status']===200, 'Official FamilyMart photo catalog renders');
        file_put_contents($preview.'/familymart_official.html', str_replace('../public/','/public/',$page['body']));
    }
}

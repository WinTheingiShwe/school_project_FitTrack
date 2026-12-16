<?php
$searchIds = [];
try {
    foreach (['FamilyMart'=>'www.family.co.jp', 'LAWSON'=>'www.lawson.co.jp', '7-Eleven'=>'www.sej.co.jp'] as $chain => $host) {
        $stmt = $pdo->prepare('INSERT INTO convenience_products (store, product_name, calories, protein, image_url, source_url)
            VALUES (:store, :name, :cal, :protein, :image, :source) RETURNING id');
        foreach ([['Boundary',500,20], ['Below',100,19.99], ['Higher',300,25.5], ['OverLimit',501,30], ['UnknownValue',200,null], ['ZeroValue',200,0]] as [$name,$cal,$protein]) {
            $stmt->execute([':store'=>$chain, ':name'=>'Fixture '.$name, ':cal'=>$cal, ':protein'=>$protein,
                ':image'=>'https://'.$host.'/demo.jpg', ':source'=>'https://'.$host.'/demo-'.$name.'.html']);
            $searchIds[] = (int)$stmt->fetchColumn();
        }
        $path = '/pages/convenience_store.php?store='.rawurlencode($chain);
        $body = requestAuth($path.'&min_protein=20&calorie_limit=500', $accounts['one'])['body'];
        checkAuth(str_contains($body,'Fixture Boundary') && str_contains($body,'Fixture Higher') &&
            strpos($body,'Fixture Higher') < strpos($body,'Fixture Boundary'), 'Inclusive protein and calorie limits, highest protein first: '.$chain);
        foreach (['Below','OverLimit','UnknownValue','ZeroValue'] as $excluded) {
            checkAuth(!str_contains($body,'Fixture '.$excluded), 'Filter excludes '.$excluded);
        }
        checkAuth(str_contains($body,'value="20"') && str_contains($body,'Clear protein filter') && !str_contains($body,'name="q"'), 'Protein replaces name search');
        $body = requestAuth($path.'&min_protein=25.5&calorie_limit=', $accounts['one'])['body'];
        checkAuth(str_contains($body,'Fixture OverLimit') && str_contains($body,'Fixture Higher') && !str_contains($body,'Fixture Boundary'), 'Protein alone supports decimal thresholds');
        $body = requestAuth($path.'&min_protein=0', $accounts['one'])['body'];
        checkAuth(str_contains($body,'Fixture ZeroValue') && !str_contains($body,'Fixture UnknownValue'), 'Unknown protein differs from zero');
        $body = requestAuth($path.'&min_protein=&calorie_limit=500', $accounts['one'])['body'];
        checkAuth(str_contains($body,'Fixture UnknownValue') && !str_contains($body,'Fixture OverLimit'), 'Calories alone allow unknown protein');
        foreach (['min_protein[]=1','min_protein=-1','min_protein=20.001','min_protein=abc'] as $query) {
            $body = requestAuth($path.'&calorie_limit=500&'.$query, $accounts['one'])['body'];
            checkAuth(str_contains($body,'role="alert"') && !str_contains($body,'Fixture Boundary'), 'Invalid protein filter rejected');
        }
    }
} finally {
    foreach ($searchIds as $id) $pdo->exec('DELETE FROM convenience_products WHERE id='.$id);
}

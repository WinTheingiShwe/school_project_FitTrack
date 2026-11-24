<?php
function filteredWeightHistory(array $page): string {
 preg_match('/<section class="weight-card history-card" id="weight-history">(.*?)<\/main>/s',$page['body'],$m);
 return $m[1] ?? '';
}
try {
 foreach ([['2004-01-31',1,70],['2004-02-01',1,69],['2004-02-29',1,68],['2004-03-01',1,67],['2004-02-15',2,99]] as [$date,$owner,$value]) {
  $pdo->exec("INSERT INTO daily_records (user_id,record_date,weight,calories) VALUES ($owner,'$date',$value,123)");
 }
 $all=requestAuth('/pages/weight.php',$accounts['one']);
 $page=requestAuth('/pages/weight.php?month=2004-02',$accounts['one']);$history=filteredWeightHistory($page);
 checkAuth(str_contains($history,'2004-02-01') && str_contains($history,'2004-02-29') && !str_contains($history,'2004-01-31') && !str_contains($history,'2004-03-01') && !str_contains($history,'2004-02-15'),'Weight month boundaries, leap day and ownership');
 preg_match('/<section class="summary-grid">.*?<\/section>/s',$all['body'],$a);
 preg_match('/<section class="summary-grid">.*?<\/section>/s',$page['body'],$b);
 checkAuth(!empty($a[0]) && $a[0]===$b[0],'Weight month does not change overview');
 foreach (['month[]=2004-02','month=2004-13','month=0000-01','month=2004-2'] as $query) {
  $bad=filteredWeightHistory(requestAuth('/pages/weight.php?'.$query,$accounts['one']));
  checkAuth(str_contains($bad,'Choose a valid month.') && !str_contains($bad,'2004-02-29'),'Invalid weight month hides unfiltered history');
 }
 $empty=filteredWeightHistory(requestAuth('/pages/weight.php?month=2003-12',$accounts['one']));
 checkAuth(str_contains($empty,'No weights for this month') && str_contains($empty,'All time'),'Empty weight month guidance');
 $clear=filteredWeightHistory(requestAuth('/pages/weight.php?month=',$accounts['one']));
 checkAuth(str_contains($clear,'2004-01-31') && str_contains($clear,'2004-03-01'),'All time restores weight history');
 checkAuth(substr_count($history,'action="weight.php?month=2004-02"')===4,'Edit and delete forms preserve weight month');
 $preview=getenv('FITTRACK_DESIGN_PREVIEW_DIR');
 if($preview && is_dir($preview))file_put_contents($preview.'/weight_month.html',str_replace('../public/','/public/',$page['body']));
 $form=['csrf_token'=>tokenAuth($page),'action'=>'edit','record_date'=>'2004-02-29','weight'=>'68.25'];
 $response=requestAuth('/pages/weight.php?month=2004-02',$accounts['one'],$form);
 checkAuth($response['status']===302 && str_contains($response['headers'],'Location: weight.php?month=2004-02#weight-history'),'Weight edit returns to selected month');
 checkAuth((float)$pdo->query("SELECT weight FROM daily_records WHERE user_id=1 AND record_date='2004-02-29'")->fetchColumn()===68.25,'Weight edit saves within month');
 $form['action']='delete';$response=requestAuth('/pages/weight.php?month=2004-02',$accounts['one'],$form);
 checkAuth($response['status']===302 && str_contains($response['headers'],'Location: weight.php?month=2004-02#weight-history'),'Weight delete returns to selected month');
 $row=$pdo->query("SELECT weight,calories FROM daily_records WHERE user_id=1 AND record_date='2004-02-29'")->fetch(PDO::FETCH_ASSOC);
 checkAuth($row['weight']===null && (int)$row['calories']===123,'Weight deletion still preserves other daily data');
} finally {
 $pdo->exec("DELETE FROM daily_records WHERE user_id IN (1,2) AND record_date IN ('2004-01-31','2004-02-01','2004-02-29','2004-03-01','2004-02-15')");
}

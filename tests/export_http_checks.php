<?php
function historyCsvRows(array $response): array {
    $stream=fopen('php://temp','r+');
    fwrite($stream,substr($response['body'],3));rewind($stream);
    $rows=[];while(($row=fgetcsv($stream,0,',','"',''))!==false)$rows[]=$row;
    fclose($stream);return $rows;
}
$exportIds=['daily_records'=>[],'training_records'=>[],'nutrition_records'=>[]];
try {
 foreach ([['2005-02-01',1],['2005-02-28',1],['2005-03-01',1],['2005-02-02',2]] as [$date,$owner]) {
  $exportIds['daily_records'][]=(int)$pdo->query("INSERT INTO daily_records (user_id,record_date,weight) VALUES ($owner,'$date',70.25) RETURNING id")->fetchColumn();
  $exportIds['training_records'][]=(int)$pdo->query("INSERT INTO training_records (user_id,training_date,training,duration) VALUES ($owner,'$date','Export workout',NULL) RETURNING id")->fetchColumn();
  $exportIds['nutrition_records'][]=(int)$pdo->query("INSERT INTO nutrition_records (user_id,nutrition_date,food_name,calories,protein,source) VALUES ($owner,'$date','Export meal',0,NULL,'manual') RETURNING id")->fetchColumn();
 }
 $special="おにぎり, \"梅\"\n小さめ";
 $stmt=$pdo->prepare('UPDATE nutrition_records SET food_name=:name WHERE id=:id');
 $stmt->execute([':name'=>$special,':id'=>$exportIds['nutrition_records'][0]]);
 $stmt->execute([':name'=>'=1+1',':id'=>$exportIds['nutrition_records'][1]]);
 $pdo->exec('UPDATE nutrition_records SET protein=0 WHERE id='.$exportIds['nutrition_records'][1]);
 $pdo->exec("UPDATE training_records SET training='  +1+1' WHERE id=".$exportIds['training_records'][0]);
 $guest=[];
 checkAuth(requestAuth('/pages/export_history.php?type=nutrition',$guest)['status']===302,'CSV requires login');
 foreach (['weight','training','nutrition'] as $type) {
  $response=requestAuth('/pages/export_history.php?type='.$type.'&month=2005-02&user_id=2',$accounts['one']);
  checkAuth($response['status']===200 && str_contains($response['headers'],'Content-Type: text/csv') && str_contains($response['headers'],'Cache-Control: no-store'),'CSV download response and no cache: '.$type);
  checkAuth(str_contains($response['headers'],'filename="fittrack-'.$type.'-2005-02.csv"') && str_starts_with($response['body'],"\xEF\xBB\xBF"),'CSV filename and UTF-8 BOM');
  $rows=historyCsvRows($response);
  // Optional local fixtures for checking the real HTTP CSV with Python.
  $fixtureDirectory = getenv('FITTRACK_EXPORT_TEST_OUTPUT');
  if ($fixtureDirectory) {
   if (!is_dir($fixtureDirectory)) throw new RuntimeException('Create the fixture output directory first.');
   if (file_put_contents($fixtureDirectory.'/fittrack-'.$type.'-2005-02.csv', $response['body']) === false) throw new RuntimeException('Cannot write export fixture.');
  }
  checkAuth(count($rows)===3 && $rows[1][0]==='2005-02-28' && $rows[2][0]==='2005-02-01','CSV month boundaries and ownership: '.$type);
  $all=historyCsvRows(requestAuth('/pages/export_history.php?type='.$type,$accounts['one']));
  checkAuth(in_array('2005-03-01',array_column($all,0),true) && !in_array('2005-02-02',array_column($all,0),true),'All-time export retains ownership');
  $empty=historyCsvRows(requestAuth('/pages/export_history.php?type='.$type.'&month=1900-01',$accounts['one']));
  checkAuth(count($empty)===1 && $empty[0][0]==='Date','Empty export contains header only');
  $html=requestAuth('/pages/'.$type.'.php?month=2005-02',$accounts['one']);
  checkAuth(str_contains($html['body'],'export_history.php?type='.$type.'&amp;month=2005-02') && str_contains($html['body'],'Download CSV'),'History offers CSV for selected month: '.$type);
  if($type==='nutrition') {
   checkAuth($rows[1][1]==="'=1+1" && $rows[2][1]===$special,'CSV quotes Japanese/comma/quote/newline and neutralizes formula');
   checkAuth((float)$rows[1][3]===0.0 && $rows[2][3]==='' && (float)$rows[2][2]===0.0,'CSV retains zero versus unknown nutrients');
  }
  if($type==='training')checkAuth($rows[2][1]==="'  +1+1" && $rows[2][2]==='','Training text formula safe and unknown time blank');
 }
 foreach (['type=bad','type[]=weight','type=weight&month=2005-13','type=training&month[]=2005-02','type=nutrition&month=0000-01'] as $query) {
  checkAuth(requestAuth('/pages/export_history.php?'.$query,$accounts['one'])['status']===400,'Malformed CSV filters rejected');
 }
 checkAuth(requestAuth('/pages/export_history.php?type=weight',$accounts['one'],[])['status']===405,'Export rejects mutation method');
 checkAuth($pdo->query('SELECT food_name FROM nutrition_records WHERE id='.$exportIds['nutrition_records'][1])->fetchColumn()==='=1+1','CSV escaping never changes stored data');
} finally {
 foreach($exportIds as $table=>$ids)foreach($ids as $id)$pdo->exec('DELETE FROM '.$table.' WHERE id='.$id);
}

<?php
$monthIds=[];
try {
 foreach ([['2004-01-31','Month before',1],['2004-02-01','Month first',1],['2004-02-29','Month leap',1],['2004-03-01','Month after',1],['2004-02-12','Private month meal',2]] as [$date,$name,$owner]) {
  $stmt=$pdo->prepare("INSERT INTO nutrition_records (user_id,nutrition_date,food_name,calories,protein,source) VALUES (:owner,:date,:name,100,10,'manual') RETURNING id");
  $stmt->execute([':owner'=>$owner,':date'=>$date,':name'=>$name]);$monthIds[]=(int)$stmt->fetchColumn();
 }
 $all=requestAuth('/pages/nutrition.php',$accounts['one']);
 $filtered=requestAuth('/pages/nutrition.php?month=2004-02',$accounts['one']);
 $currentMonth=date('Y-m');
 checkAuth(str_contains($all['body'],'href="nutrition.php?month='.$currentMonth.'#nutrition-history"') && str_contains($all['body'],'id="nutrition-history"'),'All time links to this month at the history filter');
 $current=requestAuth('/pages/nutrition.php?month='.$currentMonth,$accounts['one']);
 checkAuth(str_contains($current['body'],'Previous month') && !str_contains($current['body'],'Next month'),'Current month has no future link');
 checkAuth(str_contains($filtered['body'],'href="nutrition.php?month=2004-01#nutrition-history"') && str_contains($filtered['body'],'href="nutrition.php?month=2004-03#nutrition-history"'),'Leap February links to both adjacent months');
 $earliest=requestAuth('/pages/nutrition.php?month=0001-01',$accounts['one']);
 checkAuth(!str_contains($earliest['body'],'Previous month') && str_contains($earliest['body'],'?month=0001-02#nutrition-history'),'First supported month avoids year zero');
 checkAuth(str_contains($filtered['body'],'Month first') && str_contains($filtered['body'],'Month leap') && !str_contains($filtered['body'],'Month before') && !str_contains($filtered['body'],'Month after') && !str_contains($filtered['body'],'Private month meal'),'Month includes first/leap day and excludes neighboring months and other owner');
 preg_match('/<div class="summary-grid">.*?<section class="history-card">/s',$all['body'],$allSummary);
 preg_match('/<div class="summary-grid">.*?<section class="history-card">/s',$filtered['body'],$monthSummary);
 checkAuth(!empty($allSummary[0]) && $allSummary[0]===$monthSummary[0],"Month filter never changes today's summary");
 foreach (['month[]=2004-02','month=2004-13','month=0000-01','month=2004-2','month=%3Cscript%3E'] as $query) {
  $bad=requestAuth('/pages/nutrition.php?'.$query,$accounts['one']);
  checkAuth(str_contains($bad['body'],'Choose a valid month.') && !str_contains($bad['body'],'Month first'),'Invalid month rejected without broad results');
 }
 $empty=requestAuth('/pages/nutrition.php?month=2003-12',$accounts['one']);
 checkAuth(str_contains($empty['body'],'href="nutrition.php?month=2004-01#nutrition-history"'),'Empty December links to January of next year');
 checkAuth(str_contains($empty['body'],'No meals for this month') && str_contains($empty['body'],'All time'),'Empty month guides user');
 $cleared=requestAuth('/pages/nutrition.php?month=',$accounts['one']);
 checkAuth(str_contains($cleared['body'],'Month before') && str_contains($cleared['body'],'Month after'),'Empty month shows all history');
 $id=$monthIds[1];
 $edit=requestAuth('/pages/add_nutrition.php?edit_id='.$id.'&history_month=2004-02',$accounts['one']);
 checkAuth(str_contains($edit['body'],'name="history_month" value="2004-02"') && str_contains($edit['body'],'href="nutrition.php?month=2004-02"'),'Editor retains filtered return link');
 $preview=getenv('FITTRACK_DESIGN_PREVIEW_DIR');
 if($preview && is_dir($preview)) {
  file_put_contents($preview.'/month_history.html',str_replace('../public/','/public/',$filtered['body']));
  file_put_contents($preview.'/month_edit.html',str_replace('../public/','/public/',$edit['body']));
 }
 $form=['csrf_token'=>tokenAuth($edit),'edit_id'=>(string)$id,'history_month'=>'2004-02','nutrition_date'=>'2004-03-02','food_name'=>'Moved meal','calories'=>'123','protein'=>''];
 $saved=requestAuth('/pages/add_nutrition.php',$accounts['one'],$form);
 checkAuth($saved['status']===302 && str_contains($saved['headers'],'Location: nutrition.php?month=2004-02'),'Edit returns to selected month');
 checkAuth(!str_contains(requestAuth('/pages/nutrition.php?month=2004-02',$accounts['one'])['body'],'Moved meal'),'Moved date exits old month');
 checkAuth(str_contains(requestAuth('/pages/nutrition.php?month=2004-03',$accounts['one'])['body'],'Moved meal'),'Moved date appears in new month');
 $deleted=requestAuth('/pages/nutrition.php?month=2004-02',$accounts['one'],['csrf_token'=>tokenAuth($edit),'action'=>'delete','record_id'=>(string)$monthIds[2]]);
 checkAuth($deleted['status']===302 && str_contains($deleted['headers'],'Location: nutrition.php?month=2004-02'),'Delete returns to selected month');
 $unsafe=requestAuth('/pages/add_nutrition.php?edit_id='.$id.'&history_month=https://example.com',$accounts['one']);
 checkAuth(!str_contains($unsafe['body'],'https://example.com'),'Invalid return filter never becomes external redirect');
} finally {
 foreach ($monthIds as $id) $pdo->exec('DELETE FROM nutrition_records WHERE id='.$id);
}

<?php
function workoutHistoryBody(array $page): string {
    preg_match('/<section class="training-card history-card" id="training-history">(.*?)<\/main>/s',$page['body'],$match);
    return $match[1] ?? '';
}
$monthWorkoutIds=[];
try {
 foreach ([['2004-01-31','Previous month workout',1],['2004-02-01','First day workout',1],['2004-02-29','Leap day workout',1],['2004-03-01','Next month workout',1],['2004-02-02','Private month workout',2]] as [$date,$name,$owner]) {
  $stmt=$pdo->prepare('INSERT INTO training_records (user_id,training_date,training,duration) VALUES (:owner,:date,:name,30) RETURNING id');
  $stmt->execute([':owner'=>$owner,':date'=>$date,':name'=>$name]);$monthWorkoutIds[]=(int)$stmt->fetchColumn();
 }
 $all=requestAuth('/pages/training.php',$accounts['one']);
 $page=requestAuth('/pages/training.php?month=2004-02',$accounts['one']);$history=workoutHistoryBody($page);
 checkAuth(str_contains($history,'First day workout') && str_contains($history,'Leap day workout') && !str_contains($history,'Previous month workout') && !str_contains($history,'Next month workout') && !str_contains($history,'Private month workout'),'Workout month boundaries and ownership respected');
 preg_match('/<section class="summary-grid">.*?<\/section>/s',$all['body'],$summaryAll);
 preg_match('/<section class="summary-grid">.*?<\/section>/s',$page['body'],$summaryMonth);
 checkAuth(!empty($summaryAll[0]) && $summaryAll[0]===$summaryMonth[0],'Workout overview unchanged by history month');
 foreach (['month[]=2004-02','month=2004-13','month=0000-01','month=2004-2'] as $query) {
  $bad=workoutHistoryBody(requestAuth('/pages/training.php?'.$query,$accounts['one']));
  checkAuth(str_contains($bad,'Choose a valid month.') && !str_contains($bad,'First day workout'),'Invalid workout month does not expose all history');
 }
 $empty=workoutHistoryBody(requestAuth('/pages/training.php?month=2003-12',$accounts['one']));
 checkAuth(str_contains($empty,'No workouts for this month') && str_contains($empty,'All time'),'Empty month workout guidance');
 $clear=workoutHistoryBody(requestAuth('/pages/training.php?month=',$accounts['one']));
 checkAuth(str_contains($clear,'Previous month workout') && str_contains($clear,'Next month workout'),'All time restores workouts');
 $id=$monthWorkoutIds[1];
 $edit=requestAuth('/pages/training.php?edit_id='.$id.'&month=2004-02',$accounts['one']);
 checkAuth(str_contains($edit['body'],'action="training.php?month=2004-02#training-form"') && str_contains($edit['body'],'href="training.php?month=2004-02#training-history"'),'Workout edit and cancel keep month');
 $preview=getenv('FITTRACK_DESIGN_PREVIEW_DIR');
 if($preview && is_dir($preview)) {
  file_put_contents($preview.'/training_month.html',str_replace('../public/','/public/',$page['body']));
  file_put_contents($preview.'/training_month_edit.html',str_replace('../public/','/public/',$edit['body']));
 }
 $form=['csrf_token'=>tokenAuth($edit),'edit_id'=>(string)$id,'action'=>'save','training_date'=>'2004-03-02','training'=>'Moved workout','duration'=>'20'];
 $saved=requestAuth('/pages/training.php?month=2004-02',$accounts['one'],$form);
 checkAuth($saved['status']===302 && str_contains($saved['headers'],'Location: training.php?month=2004-02#training-history'),'Workout save returns to selected month');
 checkAuth(!str_contains(workoutHistoryBody(requestAuth('/pages/training.php?month=2004-02',$accounts['one'])),'Moved workout'),'Moved workout leaves old month');
 checkAuth(str_contains(workoutHistoryBody(requestAuth('/pages/training.php?month=2004-03',$accounts['one'])),'Moved workout'),'Moved workout enters new month');
 $deleted=requestAuth('/pages/training.php?month=2004-02',$accounts['one'],['csrf_token'=>tokenAuth($edit),'action'=>'delete','record_id'=>(string)$monthWorkoutIds[2]]);
 checkAuth($deleted['status']===302 && str_contains($deleted['headers'],'Location: training.php?month=2004-02#training-history'),'Workout delete returns to selected month');
} finally {
 foreach($monthWorkoutIds as $id)$pdo->exec('DELETE FROM training_records WHERE id='.$id);
}

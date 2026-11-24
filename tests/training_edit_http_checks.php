<?php
$stmt=$pdo->prepare("INSERT INTO training_records (user_id,training_date,training,duration) VALUES (1,:today,'Morning walk',30) RETURNING id");
$stmt->execute([':today'=>date('Y-m-d')]);$workoutId=(int)$stmt->fetchColumn();
$path='/pages/training.php?edit_id='.$workoutId;
$edit=requestAuth($path,$accounts['one']);
checkAuth($edit['status']===200 && str_contains($edit['body'],'value="Morning walk"') && str_contains($edit['body'],'value="30"'),'Workout edit prefills values');
$form=['csrf_token'=>tokenAuth($edit),'edit_id'=>(string)$workoutId,'action'=>'save','training_date'=>'2024-02-29','training'=>'Evening <walk>','duration'=>'','user_id'=>'2'];
$guest=[];checkAuth(requestAuth($path,$guest)['status']===302,'Workout editor requires authentication');
checkAuth(requestAuth($path,$accounts['two'])['status']===404,'Other owner cannot view editor');
$other=$form;$other['csrf_token']=tokenAuth(requestAuth('/pages/training.php',$accounts['two']));
checkAuth(requestAuth('/pages/training.php',$accounts['two'],$other)['status']===404,'Other owner cannot update workout');
$bad=$form;unset($bad['csrf_token']);
checkAuth(requestAuth('/pages/training.php',$accounts['one'],$bad)['status']===403,'Workout update requires CSRF');
foreach (['training_date'=>'2024-02-30','training'=>'','duration'=>'0'] as $key=>$value) {
 $bad=$form;$bad[$key]=$value;$response=requestAuth('/pages/training.php',$accounts['one'],$bad);
 checkAuth($response['status']===200 && str_contains($response['body'],'Enter a date up to today') && str_contains($response['body'],'name="edit_id"'),'Invalid edit retains editing mode');
}
foreach (['edit_id=0','edit_id=999999','edit_id=abc','edit_id[]=1'] as $query) {
 checkAuth(requestAuth('/pages/training.php?'.$query,$accounts['one'])['status']===404,'Invalid workout ID rejected');
}
$before=(int)$pdo->query('SELECT COUNT(*) FROM training_records')->fetchColumn();
checkAuth(requestAuth('/pages/training.php',$accounts['one'],$form)['status']===302,'Owned workout updated');
$record=$pdo->query('SELECT * FROM training_records WHERE id='.$workoutId)->fetch(PDO::FETCH_ASSOC);
checkAuth($record['training_date']==='2024-02-29' && $record['training']==='Evening <walk>' && $record['duration']===null && (int)$record['user_id']===1,'Date/name/unknown duration updated with owner unchanged');
checkAuth((int)$pdo->query('SELECT COUNT(*) FROM training_records')->fetchColumn()===$before,'Editing never inserts another session');
$form['duration']='45';requestAuth('/pages/training.php',$accounts['one'],$form);
checkAuth((int)$pdo->query('SELECT duration FROM training_records WHERE id='.$workoutId)->fetchColumn()===45,'Known duration can replace unknown');
$page=requestAuth('/pages/training.php',$accounts['one']);
checkAuth(str_contains($page['body'],'Evening &lt;walk&gt;') && !str_contains($page['body'],'Evening <walk>'),'Edited workout escaped');
$preview=getenv('FITTRACK_DESIGN_PREVIEW_DIR');
if($preview && is_dir($preview)) {
 file_put_contents($preview.'/workout_history.html',str_replace('../public/','/public/',$page['body']));
 $edit=requestAuth($path,$accounts['one']);
 file_put_contents($preview.'/edit_workout.html',str_replace('../public/','/public/',$edit['body']));
}
$delete=['csrf_token'=>tokenAuth($page),'action'=>'delete','record_id'=>(string)$workoutId];
$bad=$delete;unset($bad['csrf_token']);
checkAuth(requestAuth('/pages/training.php',$accounts['one'],$bad)['status']===403,'Workout deletion requires CSRF');
$other=$delete;$other['csrf_token']=tokenAuth(requestAuth('/pages/training.php',$accounts['two']));
checkAuth(requestAuth('/pages/training.php',$accounts['two'],$other)['status']===404,'Cannot delete another owner workout');
$bad=$delete;$bad['record_id']=['1'];
checkAuth(requestAuth('/pages/training.php',$accounts['one'],$bad)['status']===400,'Malformed deletion rejected');
$bad=$delete;$bad['action']='unknown';
checkAuth(requestAuth('/pages/training.php',$accounts['one'],$bad)['status']===400,'Unknown action rejected');
checkAuth(requestAuth('/pages/training.php',$accounts['one'],$delete)['status']===302,'Workout deletion succeeds');
checkAuth((int)$pdo->query('SELECT COUNT(*) FROM training_records')->fetchColumn()===$before-1,'Only chosen workout deleted');
checkAuth(requestAuth($path,$accounts['one'])['status']===404,'Deleted workout cannot be edited');

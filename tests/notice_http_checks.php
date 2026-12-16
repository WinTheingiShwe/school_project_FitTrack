<?php
function checkSuccessNotice(string $path, string $message): void {
 global $accounts;
 $other=requestAuth($path,$accounts['two']);
 checkAuth(!str_contains($other['body'],$message),'Success notice private to its session');
 $page=requestAuth($path,$accounts['one']);
 checkAuth(str_contains($page['body'],'id="app-success-notice"') && str_contains($page['body'],$message),'Successful mutation displays notice');
 $preview=getenv('FITTRACK_DESIGN_PREVIEW_DIR');
 if($preview && is_dir($preview) && $message==='Workout saved.')file_put_contents($preview.'/notice.html',str_replace('../public/','/public/',$page['body']));
 checkAuth(!str_contains(requestAuth($path,$accounts['one'])['body'],'id="app-success-notice"'),'Notice consumed once');
}
$noticeMeal=null;$noticeWorkout=null;
try {
 $token=tokenAuth(requestAuth('/pages/training.php',$accounts['one']));
 $training=['csrf_token'=>$token,'training_date'=>'2006-01-01','training'=>'Notice workout','duration'=>'30'];
 requestAuth('/pages/training.php',$accounts['one'],$training);
 $noticeWorkout=(int)$pdo->query("SELECT id FROM training_records WHERE user_id=1 AND training='Notice workout'")->fetchColumn();
 checkSuccessNotice('/pages/training.php','Workout saved.');
 $training['edit_id']=(string)$noticeWorkout;$training['duration']='40';
 requestAuth('/pages/training.php',$accounts['one'],$training);
 checkSuccessNotice('/pages/training.php','Workout updated.');
 requestAuth('/pages/training.php',$accounts['one'],['csrf_token'=>$token,'action'=>'delete','record_id'=>(string)$noticeWorkout]);
 checkSuccessNotice('/pages/training.php','Workout deleted.');
 $meal=['csrf_token'=>$token,'nutrition_date'=>'2006-01-01','food_name'=>'Notice meal','calories'=>'100','protein'=>''];
 $manualSave = requestAuth('/pages/add_nutrition.php',$accounts['one'],$meal);
 checkAuth(str_contains($manualSave['headers'], 'Location: nutrition.php?month=2006-01#meal-2006-01-01'), 'Past manual meal opens the saved month and day');
 $noticeMeal=(int)$pdo->query("SELECT id FROM nutrition_records WHERE user_id=1 AND food_name='Notice meal'")->fetchColumn();
 checkSuccessNotice('/pages/nutrition.php','Meal saved.');
 $meal['edit_id']=(string)$noticeMeal;$meal['calories']='150';
 requestAuth('/pages/add_nutrition.php',$accounts['one'],$meal);
 checkSuccessNotice('/pages/nutrition.php','Meal updated.');
 requestAuth('/pages/nutrition.php',$accounts['one'],['csrf_token'=>$token,'action'=>'delete','record_id'=>(string)$noticeMeal]);
 checkSuccessNotice('/pages/nutrition.php','Meal deleted.');
 $weight=['csrf_token'=>$token,'record_date'=>'2006-01-01','weight'=>'70','action'=>'add'];
 foreach (['add'=>'Weight saved.','edit'=>'Weight updated.','delete'=>'Weight entry deleted.'] as $action=>$message) {
  $weight['action']=$action;requestAuth('/pages/weight.php',$accounts['one'],$weight);
  checkSuccessNotice('/pages/weight.php',$message);
 }
 $invalid=$weight;$invalid['action']='add';$invalid['weight']='0';
 $bad=requestAuth('/pages/weight.php',$accounts['one'],$invalid);
 checkAuth(!str_contains($bad['body'],'id="app-success-notice"'),'Invalid save never shows success');
 requestAuth('/pages/convenience_store.php',$accounts['one'],['csrf_token'=>$token,'store'=>'FamilyMart','product_id'=>'1']);
 $catalogMeal=(int)$pdo->query('SELECT MAX(id) FROM nutrition_records')->fetchColumn();
 checkSuccessNotice('/pages/nutrition.php','Meal added from the product catalog.');
 $pdo->exec('DELETE FROM nutrition_records WHERE id='.$catalogMeal);
} finally {
 if($noticeMeal)$pdo->exec('DELETE FROM nutrition_records WHERE id='.$noticeMeal);
 if($noticeWorkout)$pdo->exec('DELETE FROM training_records WHERE id='.$noticeWorkout);
 $pdo->exec("DELETE FROM daily_records WHERE user_id=1 AND record_date='2006-01-01'");
}

<?php
$stmt=$pdo->prepare("INSERT INTO nutrition_records (user_id,nutrition_date,food_name,calories,protein,source,store,product_id) VALUES (1,:today,'Edit fixture',400,20,'convenience_store','FamilyMart',1) RETURNING id");
$stmt->execute([':today'=>date('Y-m-d')]);$mealId=(int)$stmt->fetchColumn();
$path='/pages/add_nutrition.php?edit_id='.$mealId;
$beforeProduct=$pdo->query('SELECT * FROM convenience_products WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$edit=requestAuth($path,$accounts['one']);
checkAuth($edit['status']===200 && str_contains($edit['body'],'value="Edit fixture"') && str_contains($edit['body'],'Save Changes'),'Edit preloads existing meal');
checkAuth(!str_contains($edit['body'],'<h2>Convenience Store Products</h2>'),'Edit page hides product picker');
$form=['csrf_token'=>tokenAuth($edit),'edit_id'=>(string)$mealId,'nutrition_date'=>'2024-02-29','food_name'=>'Updated <meal>','calories'=>'123.45','protein'=>'','user_id'=>'2'];
$guest=[];
checkAuth(requestAuth($path,$guest)['status']===302,'Meal editor requires login');
checkAuth(requestAuth($path,$accounts['two'])['status']===404,'Another user cannot read meal editor');
$other=$form;$other['csrf_token']=tokenAuth(requestAuth('/pages/add_nutrition.php',$accounts['two']));
checkAuth(requestAuth('/pages/add_nutrition.php',$accounts['two'],$other)['status']===404,'Another user cannot edit meal');
$bad=$form;unset($bad['csrf_token']);
checkAuth(requestAuth('/pages/add_nutrition.php',$accounts['one'],$bad)['status']===403,'Meal update requires CSRF');
foreach (['nutrition_date'=>'2024-02-30','calories'=>'-1','protein'=>['2'],'food_name'=>''] as $field=>$value) {
 $bad=$form;$bad[$field]=$value;$response=requestAuth('/pages/add_nutrition.php',$accounts['one'],$bad);
 checkAuth($response['status']===200 && str_contains($response['body'],'role="alert"') && str_contains($response['body'],'name="edit_id"'),'Invalid edit keeps form and ID');
}
foreach (['0','999999','bad','%5B%5D=1'] as $id) {
 $query=$id==='%5B%5D=1'?'edit_id%5B%5D=1':'edit_id='.$id;
 checkAuth(requestAuth('/pages/add_nutrition.php?'.$query,$accounts['one'])['status']===404,'Invalid edit IDs rejected');
}
checkAuth(requestAuth('/pages/add_nutrition.php',$accounts['one'],$form)['status']===302,'Valid edit redirects');
$row=$pdo->query('SELECT * FROM nutrition_records WHERE id='.$mealId)->fetch(PDO::FETCH_ASSOC);
checkAuth($row['nutrition_date']==='2024-02-29' && $row['food_name']==='Updated <meal>' && (float)$row['calories']===123.45 && $row['protein']===null && (int)$row['user_id']===1,'Edited fields saved with unknown protein and original owner');
checkAuth((int)$row['product_id']===1 && $row['store']==='FamilyMart' && $row['source']==='convenience_store','Editing preserves product provenance');
checkAuth($pdo->query('SELECT * FROM convenience_products WHERE id=1')->fetch(PDO::FETCH_ASSOC)===$beforeProduct,'Meal edit does not modify catalog');
$form['protein']='0';requestAuth('/pages/add_nutrition.php',$accounts['one'],$form);
checkAuth((float)$pdo->query('SELECT protein FROM nutrition_records WHERE id='.$mealId)->fetchColumn()===0.0,'Edited zero protein preserved');
$history=requestAuth('/pages/nutrition.php',$accounts['one']);
checkAuth(str_contains($history['body'],'Updated &lt;meal&gt;') && str_contains($history['body'],'edit_id='.$mealId),'History shows escaped updated meal and edit link');
$preview=getenv('FITTRACK_DESIGN_PREVIEW_DIR');
if($preview && is_dir($preview)) {
 file_put_contents($preview.'/nutrition.html',str_replace('../public/','/public/',$history['body']));
 $edit=requestAuth($path,$accounts['one']);
 file_put_contents($preview.'/edit_meal.html',str_replace('../public/','/public/',$edit['body']));
}
$delete=['csrf_token'=>tokenAuth($history),'record_id'=>(string)$mealId,'action'=>'delete'];
$bad=$delete;unset($bad['csrf_token']);
checkAuth(requestAuth('/pages/nutrition.php',$accounts['one'],$bad)['status']===403,'Meal deletion requires CSRF');
$other=$delete;$other['csrf_token']=$otherToken=tokenAuth(requestAuth('/pages/add_nutrition.php',$accounts['two']));
checkAuth(requestAuth('/pages/nutrition.php',$accounts['two'],$other)['status']===404,'Another user cannot delete meal');
$bad=$delete;$bad['record_id']=['1'];
checkAuth(requestAuth('/pages/nutrition.php',$accounts['one'],$bad)['status']===400,'Malformed delete rejected');
$beforeCount=(int)$pdo->query('SELECT COUNT(*) FROM nutrition_records')->fetchColumn();
checkAuth(requestAuth('/pages/nutrition.php',$accounts['one'],$delete)['status']===302,'Owned meal deletion succeeds');
checkAuth((int)$pdo->query('SELECT COUNT(*) FROM nutrition_records')->fetchColumn()===$beforeCount-1,'Only selected meal removed');
checkAuth(requestAuth($path,$accounts['one'])['status']===404,'Deleted meal cannot be edited');
checkAuth($pdo->query('SELECT * FROM convenience_products WHERE id=1')->fetch(PDO::FETCH_ASSOC)===$beforeProduct,'Meal deletion leaves catalog intact');

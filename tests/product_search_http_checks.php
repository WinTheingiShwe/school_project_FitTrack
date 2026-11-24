<?php
$searchIds=[];
try {
 foreach (['FamilyMart','LAWSON','7-Eleven'] as $chain) {
  foreach ([['検索用 おにぎり',300],['検索用 サラダ',100],['検索用 おにぎり 特大',600],['Search 100%_Soup <b>',200]] as [$name,$cal]) {
   $stmt=$pdo->prepare('INSERT INTO convenience_products (store,product_name,calories,image_url,source_url) VALUES (:store,:name,:cal,:image,:source) RETURNING id');
   $host=['FamilyMart'=>'www.family.co.jp','LAWSON'=>'www.lawson.co.jp','7-Eleven'=>'www.sej.co.jp'][$chain];
   $stmt->execute([':store'=>$chain,':name'=>$name,':cal'=>$cal,':image'=>'https://'.$host.'/demo.jpg',':source'=>'https://'.$host.'/demo-'.md5($name).'.html']);
   $searchIds[]=(int)$stmt->fetchColumn();
  }
  $path='/pages/convenience_store.php?store='.rawurlencode($chain).'&calorie_limit=500';
  $page=requestAuth($path.'&q='.rawurlencode('おにぎり'),$accounts['one']);
  checkAuth(str_contains($page['body'],'検索用 おにぎり') && !str_contains($page['body'],'検索用 サラダ') && !str_contains($page['body'],'検索用 おにぎり 特大'),'Name search combines with calorie limit: '.$chain);
  checkAuth(str_contains($page['body'],'value="おにぎり"') && str_contains($page['body'],'Clear search'),'Search retained and clear link provided');
  $page=requestAuth($path.'&q='.rawurlencode('100%_soup'),$accounts['one']);
  checkAuth(str_contains($page['body'],'Search 100%_Soup &lt;b&gt;') && !str_contains($page['body'],'検索用 サラダ'),'Case insensitive literal percent and underscore search');
  $page=requestAuth($path.'&q='.rawurlencode('<b>'),$accounts['one']);
  checkAuth(str_contains($page['body'],'value="&lt;b&gt;"') && !str_contains($page['body'],'value="<b>"'),'Search text escaped');
  $page=requestAuth($path.'&q='.rawurlencode('  おにぎり  '),$accounts['one']);
  checkAuth(str_contains($page['body'],'検索用 おにぎり'),'Search trims spaces');
  $page=requestAuth($path.'&q=nomatchingmeal',$accounts['one']);
  checkAuth(str_contains($page['body'],'No products found') && str_contains($page['body'],'Try a different product name'),'No-match search guidance');
  $page=requestAuth($path.'&q=',$accounts['one']);
  checkAuth(str_contains($page['body'],'検索用 おにぎり') && str_contains($page['body'],'検索用 サラダ'),'Clearing search restores eligible products');
  foreach (['q[]=1','q='.str_repeat('x',101),'q=%00'] as $query) {
   $page=requestAuth($path.'&'.$query,$accounts['one']);
   checkAuth($page['status']===200 && str_contains($page['body'],'role="alert"') && !str_contains($page['body'],'検索用 サラダ'),'Invalid search rejected without broad results');
  }
 }
} finally {
 foreach ($searchIds as $id) $pdo->exec('DELETE FROM convenience_products WHERE id='.$id);
}

<?php
$designRoutes = ['dashboard','weight','training','nutrition','add_nutrition','convenience_store','group_analytics','profile'];
$designPreview = getenv('FITTRACK_DESIGN_PREVIEW_DIR');
if ($designPreview && is_dir($designPreview)) {
    // Fictional, recent records for presentation checks; never touches the app schema.
    for ($day=0;$day<7;$day++) {
        $date=date('Y-m-d', strtotime("-$day days"));
        $value=71.8+$day*.2;
        $pdo->exec("INSERT INTO daily_records (user_id,record_date,weight) VALUES (1,'$date',$value) ON CONFLICT (user_id,record_date) DO UPDATE SET weight=EXCLUDED.weight");
    }
    $today=date('Y-m-d');
    $pdo->exec("INSERT INTO training_records (user_id,training_date,training,duration) VALUES (1,'$today','Strength training',45)");
    $pdo->exec("INSERT INTO nutrition_records (user_id,nutrition_date,food_name,calories,protein,source) VALUES (1,'$today','Chicken and rice',520,32,'manual')");
}
foreach ($designRoutes as $route) {
    $query=$route==='convenience_store'?'?store=FamilyMart&calorie_limit=600&with_photo=1':'';
    $page=requestAuth('/pages/'.$route.'.php'.$query,$accounts['one']);
    checkAuth($page['status']===200,'Designed page renders: '.$route);
    checkAuth(str_contains($page['body'],'app-theme.css') && str_contains($page['body'],'app-shell.js'), 'Shared visual system loaded: '.$route);
    checkAuth(substr_count($page['body'],'aria-current="page"')===1, 'Exactly one active navigation item: '.$route);
    checkAuth(substr_count($page['body'],'<h1')===1, 'Single page title: '.$route);
    checkAuth(str_contains($page['body'],'aria-controls="app-navigation"'), 'Accessible mobile navigation: '.$route);
    if (in_array($route, ['weight', 'training', 'nutrition'], true)) {
        checkAuth(!str_contains($page['body'], 'Download CSV') && !str_contains($page['body'], 'export_history.php'), 'History has no CSV download: '.$route);
    }
    if ($designPreview && is_dir($designPreview)) file_put_contents($designPreview.'/'.$route.'.html',str_replace('../public/','/public/',$page['body']));
}
foreach (['login','signup'] as $route) {
    $guest=[];
    $page=requestAuth('/pages/'.$route.'.php',$guest);
    checkAuth($page['status']===200 && str_contains($page['body'],'app-theme.css'),'Authentication design renders: '.$route);
    if ($designPreview && is_dir($designPreview)) file_put_contents($designPreview.'/'.$route.'.html',str_replace('../public/','/public/',$page['body']));
}

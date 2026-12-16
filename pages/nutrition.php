<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/history_filter.php';
$historyMonth = nutritionHistoryMonth($_GET['month'] ?? '');
$historyError = $historyMonth === null ? 'Choose a valid month.' : '';
$historyReturn = nutritionHistoryUrl($historyMonth ?? '');


if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../includes/db.php';

$userId = (int) $_SESSION['user_id'];

// Delete only the signed-in user's record; never mutate the product catalog.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $recordId = filter_var(formValue('record_id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (formValue('action') !== 'delete' || !$recordId) { http_response_code(400); exit('Invalid meal action.'); }
    $stmt = $pdo->prepare('DELETE FROM nutrition_records WHERE id=:id AND user_id=:owner');
    $stmt->execute([':id'=>$recordId, ':owner'=>$userId]);
    if ($stmt->rowCount() !== 1) { http_response_code(404); exit('Meal not found.'); }
    $_SESSION['fittrack_success'] = 'Meal deleted.';
    header('Location: ' . $historyReturn);
    exit;
}

// Logged-in user
$stmt = $pdo->prepare("
    SELECT name
    FROM users
    WHERE id = :user_id
");
$stmt->execute([':user_id' => $userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    http_response_code(403);
    exit('User not found.');
}

// Today's nutrition summary
$stmt = $pdo->prepare("
    SELECT
        SUM(calories) AS total_calories,
        CASE WHEN COUNT(protein) = COUNT(*) THEN SUM(protein) ELSE NULL END AS total_protein,
        COUNT(protein) AS protein_count,
        COUNT(*) AS meal_count
    FROM nutrition_records
    WHERE user_id = :user_id
      AND nutrition_date = :today
");

$stmt->execute([':user_id' => $userId, ':today' => date('Y-m-d')]);
$todayNutrition = $stmt->fetch(PDO::FETCH_ASSOC);

// Nutrition history: filter dates without changing today's summary.
$historyParams = [':user_id' => $userId];
$historyWhere = '';
$currentMonth = date('Y-m');
$previousMonth = $nextMonth = null;
if ($historyMonth === null) {
    $historyWhere = ' AND FALSE';
} elseif ($historyMonth !== '') {
    $start = new DateTimeImmutable($historyMonth . '-01');
    $end = $start->modify('+1 month');
    if ($historyMonth > '0001-01' && $historyMonth <= $currentMonth) {
        $previousMonth = $start->modify('-1 month')->format('Y-m');
    }
    if ($historyMonth < $currentMonth) {
        $nextMonth = $end->format('Y-m');
    }
    $historyWhere = ' AND nutrition_date >= :month_start AND nutrition_date < :month_end';
    $historyParams[':month_start'] = $start->format('Y-m-d');
    $historyParams[':month_end'] = $end->format('Y-m-d');
}

$stmt = $pdo->prepare("
    SELECT
        id,
        nutrition_date,
        food_name,
        calories,
        protein,
        source,
        store
    FROM nutrition_records
    WHERE user_id = :user_id
      $historyWhere
    ORDER BY nutrition_date DESC, created_at DESC
");

$stmt->execute($historyParams);
$nutritionHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group nutrition history by date
$groupedHistory = [];

foreach ($nutritionHistory as $record) {
    $date = $record['nutrition_date'];

    if (!isset($groupedHistory[$date])) {
        $groupedHistory[$date] = [
            'items' => [],
            'total_calories' => 0,
            'total_protein' => 0,
            'protein_complete' => true
        ];
    }

    $groupedHistory[$date]['items'][] = $record;
    if ($record['protein'] === null) $groupedHistory[$date]['protein_complete'] = false;

    $groupedHistory[$date]['total_calories']
        += (float) $record['calories'];

    $groupedHistory[$date]['total_protein']
        += (float) ($record['protein'] ?? 0);
}

$totalCalories = $todayNutrition['total_calories'] !== null ? (float) $todayNutrition['total_calories'] : null;
$totalProtein = $todayNutrition['total_protein'] !== null ? (float) $todayNutrition['total_protein'] : null;
$mealCount = (int) $todayNutrition['meal_count'];

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$initial = mb_strtoupper(mb_substr($user['name'], 0, 1));
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Nutrition | FitTrack</title>

    <link
        rel="stylesheet"
        href="../public/css/nutrition.css?v=4"
    >
    <link rel="stylesheet" href="../public/css/app-theme.css?v=9">
    <script src="../public/js/app-shell.js?v=2" defer></script>
</head>

<body class="fittrack-app app-nutrition">
<?php
require_once __DIR__ . '/../includes/app_shell.php';
renderFittrackNavigation('nutrition', $currentUser);
?>
<main class="main" id="main-content" tabindex="-1">

    <!-- Page Header -->
    <div class="page-header">

        <div>
            <span class="eyebrow">
                HEALTH & WELLNESS
            </span>

            <h1>Nutrition</h1>

            <p>
                Track your meals, calories,
                and protein intake.
            </p>
        </div>

        <!-- Only Add Nutrition Button -->
        <a
            href="add_nutrition.php"
            class="primary-button"
        >
            + Add Nutrition
        </a>

    </div>

    <!-- Today's Overview -->
    <section class="section-heading">

        <div>
            <h2>Today's Overview</h2>

            <p>
                <?= date('F j, Y') ?>
                · Your personal nutrition summary
            </p>
        </div>

    </section>

    <div class="summary-grid">

        <!-- Calories -->
        <article class="summary-card">

            <div class="summary-top">

                <span class="summary-icon purple">
                    ◈
                </span>

                <span class="summary-tag">
                    TODAY
                </span>

            </div>

            <p class="summary-label">
                Calories Consumed
            </p>

            <div class="summary-value">

                <?= $totalCalories !== null ? number_format($totalCalories, 2) : '—' ?>

                <small>kcal</small>

            </div>

            <p class="summary-note">
                Total calories recorded today
            </p>

        </article>

        <!-- Protein -->
        <article class="summary-card">

            <div class="summary-top">

                <span class="summary-icon pink">
                    ◆
                </span>

                <span class="summary-tag">
                    TODAY
                </span>

            </div>

            <p class="summary-label">
                Protein Intake
            </p>

            <div class="summary-value">

                <?= $totalProtein !== null ? number_format($totalProtein, 2) : '—' ?>

                <small>g</small>

            </div>

            <p class="summary-note">
                <?= (int) $todayNutrition['protein_count'] ?> of <?= $mealCount ?> entries have protein; total shown only when complete
            </p>

        </article>

        <!-- Meals -->
        <article class="summary-card">

            <div class="summary-top">

                <span class="summary-icon blue">
                    ▤
                </span>

                <span class="summary-tag">
                    TODAY
                </span>

            </div>

            <p class="summary-label">
                Food Entries Recorded
            </p>

            <div class="summary-value">

                <?= $mealCount ?>

                <small>entries</small>

            </div>

            <p class="summary-note">
                Number of food entries today
            </p>

        </article>

    </div>

    <!-- Nutrition History -->
    <section class="history-card">

        <div class="card-heading">

            <div>

                <span class="eyebrow">
                    YOUR FOOD JOURNAL
                </span>

                <h2>Nutrition History</h2>

                <p>
                    Review your recorded meals
                    and daily totals.
                </p>

            </div>

            <!-- Add Meal button removed -->

        </div>

        <form method="GET" action="nutrition.php#nutrition-history" id="nutrition-history" class="history-month-filter">
            <div class="form-group">
                <label for="history-month">History month</label>
                <input type="month" id="history-month" name="month" max="<?= e($currentMonth) ?>" value="<?= e($historyMonth ?? '') ?>">
            </div>
            <button type="submit" class="filter-button">Apply</button>
            <?php if ($previousMonth): ?>
                <a href="<?= e(nutritionHistoryUrl($previousMonth)) ?>#nutrition-history" class="back-button">← Previous month</a>
            <?php endif; ?>
            <?php if ($nextMonth): ?>
                <a href="<?= e(nutritionHistoryUrl($nextMonth)) ?>#nutrition-history" class="back-button">Next month →</a>
            <?php elseif (!$historyMonth || $historyMonth > $currentMonth): ?>
                <a href="<?= e(nutritionHistoryUrl($currentMonth)) ?>#nutrition-history" class="back-button">This month</a>
            <?php endif; ?>
            <a href="nutrition.php#nutrition-history" class="back-button">All time</a>
            <?php if ($historyMonth !== null): ?>
            <a href="export_history.php?<?= e(http_build_query(['type' => 'nutrition', 'month' => $historyMonth])) ?>" class="back-button">Download CSV</a>
            <?php endif; ?>
        </form>
        <p class="history-filter-note">Showing: <?= $historyMonth ? e($historyMonth) : ($historyError ? 'Invalid month' : 'All time') ?>. Today's overview remains unchanged.</p>
        <?php if ($historyError): ?><p role="alert" class="error-message"><?= e($historyError) ?></p><?php endif; ?>

        <?php if (empty($groupedHistory)): ?>

            <div class="empty-history">

                <div class="empty-icon">
                    ◈
                </div>

                <h3>
                    <?= $historyMonth ? 'No meals for this month' : 'No nutrition records yet' ?>
                </h3>

                <p>
                    <?= $historyMonth ? 'Choose another month or All time to see more records.' : 'Add your first meal to start tracking your daily nutrition.' ?>
                </p>

                <!-- Duplicate button removed -->

            </div>

        <?php else: ?>

            <div class="history-list">

                <?php foreach ($groupedHistory as $date => $day): ?>

                    <div class="history-day" id="meal-<?= e($date) ?>">

                        <!-- Date -->
                        <div class="history-date-row">

                            <div>

                                <span class="date-label">
                                    MEAL LOG
                                </span>

                                <h3>
                                    <?= e(
                                        date(
                                            'F j, Y',
                                            strtotime($date)
                                        )
                                    ) ?>
                                </h3>

                            </div>

                            <span class="meal-count">

                                <?= count($day['items']) ?>
                                items

                            </span>

                        </div>

                        <!-- Food Items -->
                        <div class="meal-list">

                            <?php foreach ($day['items'] as $item): ?>

                                <div class="meal-item">

                                    <div class="meal-info">

                                        <div class="food-icon">
                                            ◈
                                        </div>

                                        <div>

                                            <strong>
                                                <?= e($item['food_name']) ?>
                                            </strong>

                                            <span>

                                                <?php if (
                                                    $item['source'] === 'convenience_store'
                                                ): ?>

                                                    <?= e(
                                                        $item['store']
                                                        ?: 'Convenience Store'
                                                    ) ?>

                                                <?php else: ?>

                                                    Manual Entry

                                                <?php endif; ?>

                                            </span>

                                        </div>

                                    </div>

                                    <div class="meal-values">

                                        <strong>

                                            <?= number_format(
                                                (float) $item['calories'],
                                                2
                                            ) ?>

                                            kcal

                                        </strong>

                                        <span>

                                            P
                                            <?= $item['protein'] !== null ? number_format((float) $item['protein'], 2) : 'Unknown' ?>

                                            g

                                        </span>

                                    </div>

                                    <div class="meal-actions">
                                        <a class="edit-button" href="add_nutrition.php?<?= e(http_build_query(['edit_id'=>(int)$item['id'], 'history_month'=>$historyMonth ?? ''])) ?>" aria-label="Edit <?= e($item['food_name']) ?>">Edit</a>
                                        <form method="POST" action="<?= e($historyReturn) ?>" onsubmit="return confirm('Delete this meal from your history? This cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="record_id" value="<?= (int)$item['id'] ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <button class="delete-button" type="submit" aria-label="Delete <?= e($item['food_name']) ?>">Delete</button>
                                        </form>
                                    </div>
                                </div>

                            <?php endforeach; ?>

                        </div>

                        <!-- Daily Total -->
                        <div class="daily-total">

                            <strong>
                                Daily Total
                            </strong>

                            <div>

                                <span>

                                    <?= number_format(
                                        $day['total_calories'],
                                        2
                                    ) ?>

                                    kcal

                                </span>

                                <span>

                                    P
                                    <?= $day['protein_complete'] ? number_format($day['total_protein'], 2) : 'Incomplete' ?>

                                    g

                                </span>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</main>



</body>
</html>

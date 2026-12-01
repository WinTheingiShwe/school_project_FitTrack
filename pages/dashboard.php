<?php
require_once __DIR__ . '/../includes/auth.php';

require_once __DIR__ . '/../includes/dashboard_analytics.php';

require_once __DIR__ . '/../includes/db.php';

/* HTML escaping */
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/* Selected month */
$year = filter_input(
    INPUT_GET,
    'year',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 2020, 'max_range' => 2100]]
);

$month = filter_input(
    INPUT_GET,
    'month',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 12]]
);

$year = $year ?: (int) date('Y');
$month = $month ?: (int) date('n');

$monthStart = sprintf('%04d-%02d-01', $year, $month);
$startDate = new DateTimeImmutable($monthStart);
$endDate = $startDate->modify('+1 month')->format('Y-m-d');
$previousStart = $startDate->modify('-1 month')->format('Y-m-d');
$trendStart = $startDate->modify('-6 days')->format('Y-m-d');
$todayDate = new DateTimeImmutable('today');
$isCurrentMonth = $startDate->format('Y-m') === $todayDate->format('Y-m');
$isFutureMonth = $startDate > $todayDate;
$comparisonPeriod = $isCurrentMonth
    ? $startDate->format('M j') . '–' . $todayDate->format('M j, Y') . ' (month to date) vs '
        . $startDate->modify('-1 month')->format('M Y') . ' (full month)'
    : $startDate->format('M Y') . ' vs ' . $startDate->modify('-1 month')->format('M Y')
        . ($isFutureMonth ? ' · selected month has not started' : ' · full calendar months');

/* User information */
$stmt = $pdo->prepare("
    SELECT id, name, goal_weight
    FROM users
    WHERE id = :user_id
");
$stmt->execute([':user_id' => $userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: logout.php');
    exit;
}

$userName = $user['name'];
$goalWeight = $user['goal_weight'];

/* Include the preceding six days for the rolling average. */
$stmt = $pdo->prepare("
    SELECT record_date, weight
    FROM daily_records
    WHERE user_id = :user_id
      AND record_date >= :start_date
      AND record_date < :end_date
      AND weight IS NOT NULL
    ORDER BY record_date ASC
");
$stmt->execute([
    ':user_id' => $userId,
    ':start_date' => $trendStart,
    ':end_date' => $endDate
]);
$weightRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);
$trendWeightRecords = $weightRecords;
$weightRecords = array_values(array_filter($weightRecords, fn($record) => $record['record_date'] >= $monthStart));

$weightLabels = [];
$weightValues = [];

foreach ($weightRecords as $record) {
    $weightLabels[] = date('M d', strtotime($record['record_date']));
    $weightValues[] = (float) $record['weight'];
}

$currentWeight = !empty($weightValues)
    ? end($weightValues)
    : null;

$weightChange = count($weightValues) >= 2
    ? end($weightValues) - $weightValues[0]
    : null;

/* Training records */
$stmt = $pdo->prepare("
    SELECT training_date, duration
    FROM training_records
    WHERE user_id = :user_id
      AND training_date >= :start_date
      AND training_date < :end_date
    ORDER BY training_date
");
$stmt->execute([
    ':user_id' => $userId,
    ':start_date' => $monthStart,
    ':end_date' => $endDate
]);
$trainingRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);

$gymDates = [];

foreach ($trainingRecords as $record) {
    $gymDates[$record['training_date']] = true;
}

$gymVisits = count($gymDates);

/* Weekly gym visits */
$gymWeekly = [0, 0, 0, 0, 0];

foreach (array_keys($gymDates) as $date) {
    $day = (int) date('j', strtotime($date));
    $weekIndex = min(4, intdiv($day - 1, 7));
    $gymWeekly[$weekIndex]++;
}

/* Nutrition daily totals */
$stmt = $pdo->prepare("
    SELECT
        nutrition_date,
        SUM(calories) AS total_calories,
        CASE WHEN COUNT(protein) = COUNT(*) THEN SUM(protein) ELSE NULL END AS total_protein
    FROM nutrition_records
    WHERE user_id = :user_id
      AND nutrition_date >= :start_date
      AND nutrition_date < :end_date
    GROUP BY nutrition_date
    ORDER BY nutrition_date
");
$stmt->execute([
    ':user_id' => $userId,
    ':start_date' => $monthStart,
    ':end_date' => $endDate
]);
$nutritionRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);

$nutritionLabels = [];
$calorieValues = [];
$proteinValues = [];

foreach ($nutritionRecords as $record) {
    $nutritionLabels[] = date('M d', strtotime($record['nutrition_date']));
    $calorieValues[] = (float) $record['total_calories'];
    if ($record['total_protein'] !== null) {
        $proteinValues[] = (float) $record['total_protein'];
    }
}

$averageCalories = count($calorieValues) > 0
    ? array_sum($calorieValues) / count($calorieValues)
    : null;

$averageProtein = count($proteinValues) > 0
    ? array_sum($proteinValues) / count($proteinValues)
    : null;

/* Previous month comparison */
$stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT training_date)
    FROM training_records
    WHERE user_id = :user_id
      AND training_date >= :start_date
      AND training_date < :end_date
");
$stmt->execute([
    ':user_id' => $userId,
    ':start_date' => $previousStart,
    ':end_date' => $monthStart
]);
$previousGymVisits = (int) $stmt->fetchColumn();

$gymDifference = $gymVisits - $previousGymVisits;

$analytics = buildDashboardAnalytics($trendWeightRecords, $trainingRecords, $nutritionRecords, $startDate, $todayDate);
$analytics['gymWeekly'] = array_slice($gymWeekly, 0, count($analytics['weekLabels']));
$analytics['goalWeight'] = $goalWeight !== null ? (float) $goalWeight : null;
$analyticsJson = json_encode($analytics, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);


?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | FitTrack</title>

    <link rel="stylesheet" href="../public/css/dashboard.css?v=7">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="../public/css/app-theme.css?v=9">
    <script src="../public/js/app-shell.js?v=2" defer></script>
</head>

<body class="fittrack-app app-dashboard">
<?php
require_once __DIR__ . '/../includes/app_shell.php';
renderFittrackNavigation('dashboard', $currentUser);
?>
<main class="main" id="main-content" tabindex="-1">

    <!-- Page Header -->
    <div class="page-header">
        <div>
            <h1 class="page-title">Dashboard</h1>
            <p class="page-description">
                Track your progress and understand your fitness data.
            </p>
        </div>

        <form method="GET" class="date-selector">
            <select name="year" aria-label="Year">
                <?php for ($y = max($year, (int) date('Y')); $y >= 2020; $y--): ?>
                    <option value="<?= $y ?>"
                        <?= $year === $y ? 'selected' : '' ?>>
                        <?= $y ?>
                    </option>
                <?php endfor; ?>
            </select>

            <select name="month" aria-label="Month">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>"
                        <?= $month === $m ? 'selected' : '' ?>>
                        <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                    </option>
                <?php endfor; ?>
            </select>

            <button type="submit" class="filter-button">
                Apply
            </button>
        </form>
    </div>

    <!-- Summary Cards -->
    <section class="summary-grid">

        <div class="summary-card">
            <div class="summary-label">Latest Weight · Selected Month</div>
            <div class="summary-value">
                <?= $currentWeight !== null
                    ? number_format($currentWeight, 1) . ' kg'
                    : '--' ?>
            </div>
            <div class="summary-note">
                <?php if ($weightChange !== null): ?>
                    <?= $weightChange > 0 ? '+' : '' ?>
                    <?= number_format($weightChange, 1) ?> kg this month
                <?php else: ?>
                    No comparison available
                <?php endif; ?>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Gym Visits</div>
            <div class="summary-value">
                <?= $gymVisits ?>
            </div>
            <div class="summary-note">
                <?= $gymDifference > 0 ? '+' : '' ?>
                <?= $gymDifference ?> vs previous month
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Avg. Daily Calories</div>
            <div class="summary-value">
                <?= $averageCalories !== null
                    ? number_format($averageCalories, 0) . ' kcal'
                    : '--' ?>
            </div>
            <div class="summary-note">
                <?= count($calorieValues) ?> logged <?= count($calorieValues) === 1 ? 'day' : 'days' ?> · missing days excluded
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Avg. Daily Protein</div>
            <div class="summary-value">
                <?= $averageProtein !== null
                    ? number_format($averageProtein, 1) . ' g'
                    : '--' ?>
            </div>
            <div class="summary-note">
                <?= count($proteinValues) ?> <?= count($proteinValues) === 1 ? 'day' : 'days' ?> with complete protein data
            </div>
        </div>

    </section>

    <!-- Monthly Analysis -->
    <section class="analysis-section">

        <h2 class="section-title">Monthly Analysis</h2>
        <p class="section-description">
            Your weight, workout activity, and nutrition trends.
        </p>

        <div class="graph-grid">

            <!-- Weight Trend -->
            <article class="graph-card weight-graph">
                <div class="graph-header">
                    <div>
                        <h3 class="graph-title">Weight Trend</h3>
                        <p class="graph-description">
                            Daily weight, trailing 7-day average, and your goal
                        </p>
                    </div>
                    <div class="graph-icon">⚖</div>
                </div>

                <div class="chart-area">
                    <?php if (!empty($weightValues)): ?>
                        <canvas id="weightChart"></canvas>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-state-title">
                                No weight records yet
                            </div>
                            <div class="empty-state-text">
                                Add weight records to see your trend.
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </article>

            <!-- Gym Activity -->
            <article class="graph-card gym-graph">
                <div class="graph-header">
                    <div>
                        <h3 class="graph-title">Gym Activity</h3>
                        <p class="graph-description">
                            Training days and recorded minutes · grouped by day of month
                        </p>
                    </div>
                    <div class="graph-icon">◆</div>
                </div>

                <div class="chart-area">
                    <canvas id="gymChart"></canvas>
                </div>
            </article>

            <!-- Calories -->
            <article class="graph-card calories-graph">
                <div class="graph-header">
                    <div>
                        <h3 class="graph-title">Nutrition Trends</h3>
                        <p class="graph-description">
                            Calories (left axis) and protein in grams (right axis)
                        </p>
                    </div>
                    <div class="graph-icon">◈</div>
                </div>

                <div class="chart-area">
                    <?php if (!empty($calorieValues)): ?>
                        <canvas id="calorieChart"></canvas>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-state-title">
                                No nutrition records yet
                            </div>
                            <div class="empty-state-text">
                                Log meals to see calorie trends.
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </article>

            <!-- Monthly Comparison -->
            <article class="graph-card comparison-graph">
                <div class="graph-header">
                    <div>
                        <h3 class="graph-title">Monthly Comparison</h3>
                        <p class="graph-description">
                            <?= e($comparisonPeriod) ?>
                        </p>
                    </div>
                    <div class="graph-icon">▥</div>
                </div>

                <div class="comparison-content">
                    <div class="comparison-row">
                        <span>Gym Visits</span>
                        <strong><?= $gymVisits ?> <?= $gymVisits === 1 ? 'day' : 'days' ?></strong>
                    </div>

                    <div class="comparison-row">
                        <span><?= e($startDate->modify('-1 month')->format('M Y')) ?></span>
                        <strong><?= $previousGymVisits ?> <?= $previousGymVisits === 1 ? 'day' : 'days' ?></strong>
                    </div>

                    <div class="comparison-row">
                        <span>Difference</span>
                        <strong>
                            <?= $gymDifference > 0 ? '+' : '' ?>
                            <?= $gymDifference ?> <?= abs($gymDifference) === 1 ? 'day' : 'days' ?>
                        </strong>
                    </div>

                    <div class="comparison-row">
                        <span>Goal Weight</span>
                        <strong>
                            <?= $goalWeight !== null
                                ? number_format((float) $goalWeight, 1) . ' kg'
                                : 'Not set' ?>
                        </strong>
                    </div>
                </div>
                <?php if ($isCurrentMonth): ?>
                <p class="analysis-footnote">This month is shown through <?= e($todayDate->format('M j, Y')) ?>. The previous month covers all calendar days, so these totals are not directly comparable.</p>
                <?php elseif ($isFutureMonth): ?>
                <p class="analysis-footnote">The selected month has not started. A completed-month comparison is not available yet.</p>
                <?php endif; ?>
            </article>

        </div>
    </section>

    <section class="insight-strip" aria-label="Monthly insights">
        <div><span class="insight-label">Recorded training time</span><strong><?= number_format($analytics['minutes']) ?> <small>min</small></strong><p><?= $analytics['timedSessions'] ?> of <?= count($trainingRecords) ?> sessions have duration</p></div>
        <div><span class="insight-label">Average session</span><strong><?= $analytics['averageMinutes'] !== null ? number_format($analytics['averageMinutes'], 1) . ' <small>min</small>' : '—' ?></strong><p>Only sessions with recorded duration</p></div>
        <div><span class="insight-label">Distance to goal</span><strong><?= $currentWeight !== null && $goalWeight !== null ? number_format(abs($currentWeight - (float) $goalWeight), 1) . ' <small>kg</small>' : '—' ?></strong><p><?= $goalWeight !== null ? 'From latest weight in selected month' : 'Set your goal in Profile' ?></p></div>
    </section>

    <section class="coverage-card" aria-labelledby="coverage-title">
        <div class="graph-header"><div><h2 id="coverage-title" class="graph-title">Your recording consistency</h2><p class="graph-description"><?= e($startDate->format('F Y')) ?> · <?= $analytics['loggedDays'] ?> / <?= $analytics['eligibleDays'] ?> elapsed days have a record</p></div><strong class="coverage-score"><?= $analytics['coveragePercent'] !== null ? $analytics['coveragePercent'] . '%' : '—' ?></strong></div>
        <div class="coverage-grid">
            <?php foreach ($analytics['coverage'] as $day): ?>
                <span class="coverage-day level-<?= $day['count'] ?><?= $day['future'] ? ' future' : '' ?>" title="<?= e($startDate->format('M')) ?> <?= $day['day'] ?>: <?= $day['count'] ?> categories logged<?= $day['future'] ? ' (future date, excluded from rate)' : '' ?>"><?= $day['day'] ?><span class="sr-only">: <?= $day['count'] ?> categories logged<?= $day['future'] ? ', future date' : '' ?></span></span>
            <?php endforeach; ?>
        </div>
        <p class="analysis-footnote">Shade shows 0–3 categories recorded: weight, training, nutrition. Any one counts as a logged day. Future days are excluded from the rate. Rest days need no workout.</p>
    </section>

    <details class="data-details">
        <summary>View daily data &amp; calculation notes</summary>
        <p class="analysis-footnote">The 7-day average uses available weight measurements from that day and the preceding six calendar days, including the previous month. At least two measurements are required. Gaps are not zeros. Protein is omitted when any meal that day has no protein value. Training minutes exclude sessions without duration.</p>
        <div class="data-table-scroll"><table><caption><?= e($startDate->format('F Y')) ?> · daily source values</caption><thead><tr><th scope="col">Date</th><th scope="col">Weight (kg)</th><th scope="col">7-day avg (kg)</th><th scope="col">Calories (kcal)</th><th scope="col">Protein (g)</th></tr></thead><tbody>
        <?php foreach ($analytics['labels'] as $i => $label): ?>
            <tr><th scope="row"><?= e($label) ?></th><?php foreach (['weights', 'movingAverage', 'calories', 'protein'] as $metric): ?><td><?= $analytics[$metric][$i] !== null ? number_format($analytics[$metric][$i], 1) : '—' ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </details>
    <p id="chart-status" class="analysis-footnote" role="status"></p>
    <noscript><p>Enable JavaScript to view charts. Daily values are available in the table above.</p></noscript>

</main>

<script type="application/json" id="dashboard-data"><?= $analyticsJson ?></script>
<script src="../public/js/dashboard.js?v=1"></script>

</body>
</html>


<?php
require_once __DIR__ . '/../includes/auth.php';
$userName = $currentUser['name'];

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function percentText($value) {
    if ($value === null) return '--';
    return sprintf('%+.2f%%', (float)$value);
}

$year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 2020, 'max_range' => 2100]
]);
$month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 12]
]);

$year = $year ?: (int)date('Y');
$month = $month ?: (int)date('n');

$start = sprintf('%04d-%02d-01', $year, $month);
$startDate = new DateTimeImmutable($start);
$end = $startDate->modify('+1 month')->format('Y-m-d');

// Exclude future dates, including future months.
$end = min($end, (new DateTimeImmutable('tomorrow'))->format('Y-m-d'));

/*
 * One row per active user:
 * - Weight change requires at least two records
 * - Gym visits count distinct training dates
 * - Nutrition average is based on logged days
 */
$sql = "
WITH weight_data AS (
    SELECT
        user_id,
        COUNT(*) AS record_count,
        (ARRAY_AGG(weight ORDER BY record_date ASC))[1] AS first_weight,
        (ARRAY_AGG(weight ORDER BY record_date DESC))[1] AS last_weight
    FROM daily_records
    WHERE record_date >= :w_start
      AND record_date < :w_end
      AND weight > 0
    GROUP BY user_id
),
training_data AS (
    SELECT
        user_id,
        COUNT(DISTINCT training_date) AS gym_visits
    FROM training_records
    WHERE training_date >= :t_start
      AND training_date < :t_end
    GROUP BY user_id
),
nutrition_days AS (
    SELECT
        user_id,
        nutrition_date,
        SUM(calories) AS calories,
        CASE WHEN COUNT(protein) = COUNT(*) THEN SUM(protein) ELSE NULL END AS protein
    FROM nutrition_records
    WHERE nutrition_date >= :n_start
      AND nutrition_date < :n_end
    GROUP BY user_id, nutrition_date
),
nutrition_data AS (
    SELECT
        user_id,
        AVG(calories) AS avg_calories,
        AVG(protein) AS avg_protein
    FROM nutrition_days
    GROUP BY user_id
),
per_user AS (
    SELECT
        u.id AS user_id,
        CASE
            WHEN w.record_count >= 2
            THEN ROUND(
                ((w.last_weight - w.first_weight)
                / NULLIF(w.first_weight, 0) * 100)::numeric,
                2
            )
            ELSE NULL
        END AS weight_change_percent,
        COALESCE(t.gym_visits, 0) AS gym_visits,
        n.avg_calories,
        n.avg_protein
    FROM users u
    LEFT JOIN weight_data w ON w.user_id = u.id
    LEFT JOIN training_data t ON t.user_id = u.id
    LEFT JOIN nutrition_data n ON n.user_id = u.id
    WHERE w.user_id IS NOT NULL
       OR t.user_id IS NOT NULL
       OR n.user_id IS NOT NULL
)
SELECT
    COUNT(*) AS active_users,
    COUNT(weight_change_percent) AS weight_users,
    COUNT(avg_calories) AS nutrition_users,
    COUNT(avg_protein) AS protein_users,
    ROUND(AVG(weight_change_percent), 2) AS avg_weight_change,
    ROUND(AVG(gym_visits), 2) AS avg_gym_visits,
    ROUND(AVG(avg_calories)::numeric, 0) AS avg_calories,
    ROUND(AVG(avg_protein)::numeric, 1) AS avg_protein,
    MAX(CASE WHEN user_id = :my_id THEN weight_change_percent END) AS my_weight_change,
    MAX(CASE WHEN user_id = :my_id THEN gym_visits END) AS my_gym_visits
FROM per_user
";

$stmt = $pdo->prepare($sql);
$stmt->execute([
    ':w_start' => $start,
    ':w_end' => $end,
    ':t_start' => $start,
    ':t_end' => $end,
    ':n_start' => $start,
    ':n_end' => $end,
    ':my_id' => $userId
]);

$data = $stmt->fetch(PDO::FETCH_ASSOC);

$activeUsers = (int)$data['active_users'];
$weightUsers = (int)$data['weight_users'];
$nutritionUsers = (int)$data['nutrition_users'];

$canShowGym = $activeUsers >= 10;
$canShowWeight = $weightUsers >= 10;
$canShowNutrition = $nutritionUsers >= 10;
$canShowProtein = (int)$data['protein_users'] >= 10;

$gymAverage = $canShowGym ? $data['avg_gym_visits'] : null;
$weightAverage = $canShowWeight ? $data['avg_weight_change'] : null;
$calorieAverage = $canShowNutrition ? $data['avg_calories'] : null;
$proteinAverage = $canShowProtein ? $data['avg_protein'] : null;

$myGym = $data['my_gym_visits'];
$myWeight = $data['my_weight_change'];

$gymChartValues = $canShowGym
    ? [
        $myGym !== null ? (float)$myGym : null,
        (float)$gymAverage
    ]
    : [];

$weightChartValues = $canShowWeight
    ? [
        $myWeight !== null ? (float)$myWeight : null,
        (float)$weightAverage
    ]
    : [];


function jsData($value) {
    return json_encode(
        $value,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Group Analytics | FitTrack</title>

    <link rel="stylesheet" href="/public/css/dashboard.css">
    <link rel="stylesheet" href="/public/css/group_analytics.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

<aside class="sidebar">
    <div class="sidebar-title">✦ FitTrack</div>
    <nav>
        <a href="dashboard.php">▦ Dashboard</a>
        <a href="weight.php">⚖ Weight</a>
        <a href="training.php">◆ Training</a>
        <a href="nutrition.php">◈ Nutrition</a>
        <a href="group_analytics.php" class="active" aria-current="page">▤ Group Analytics</a>
        <a href="profile.php">◉ Profile</a>
    </nav>
</aside>

<header class="header">
    <div class="logo">Group Analytics</div>
    <div class="user-name"><?= h($userName) ?></div>
</header>

<main class="main">
    <div class="page-header">
        <div>
            <h1 class="page-title">Group Analytics</h1>
            <p class="page-description">
                Compare your progress with aggregated group averages.
            </p>
        </div>

        <form method="GET" class="date-selector">
            <select name="year" aria-label="Year">
                <?php for ($y = (int)date('Y'); $y >= 2020; $y--): ?>
                    <option value="<?= $y ?>" <?= $year === $y ? 'selected' : '' ?>>
                        <?= $y ?>
                    </option>
                <?php endfor; ?>
            </select>

            <select name="month" aria-label="Month">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $month === $m ? 'selected' : '' ?>>
                        <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                    </option>
                <?php endfor; ?>
            </select>

            <button class="filter-button" type="submit">Apply</button>
        </form>
    </div>

    <section class="summary-grid">
        <div class="summary-card">
            <div class="summary-label">Active Users</div>
            <div class="summary-value"><?= $activeUsers ?></div>
            <div class="summary-note">Users with records this month</div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Avg. Weight Change</div>
            <div class="summary-value">
                <?= $canShowWeight ? percentText($weightAverage) : '--' ?>
            </div>
            <div class="summary-note">
                <?= $canShowWeight ? 'Average of users with two weight records' : 'At least 10 valid users required' ?>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Avg. Gym Visits</div>
            <div class="summary-value">
                <?= $canShowGym ? number_format((float)$gymAverage, 1) : '--' ?>
            </div>
            <div class="summary-note">
                <?= $canShowGym ? 'Recorded training days per active user' : 'At least 10 active users required' ?>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Avg. Daily Protein</div>
            <div class="summary-value">
                <?= $canShowProtein
                    ? number_format((float)$proteinAverage, 1) . ' g'
                    : '--' ?>
            </div>
            <div class="summary-note">
                <?= $canShowProtein ? 'Complete protein days; equal weight per user' : 'At least 10 users with complete protein days required' ?>
            </div>
        </div>
    </section>

    <?php if (!$canShowGym): ?>
        <section class="privacy-notice">
            <div class="notice-icon">🔒</div>
            <div class="notice-body">
                <h2>Group comparison is not available yet</h2>
                <p>
                    Average of users with two weight recordss require at least 10 active users.
                    Individual user records are never shown.
                </p>
                <div class="progress-track">
                    <div class="progress-fill"
                         style="width: <?= min(100, $activeUsers * 10) ?>%"></div>
                </div>
                <small><?= $activeUsers ?> / 10 active users</small>
            </div>
        </section>

<?php endif; ?>


    <section class="analysis-section">
        <h2 class="section-title">My Progress vs Group Average</h2>
        <p class="section-description">
            Your own data compared with aggregated user data.
        </p>

        <div class="graph-grid">
            <article class="graph-card">
                <div class="graph-header">
                    <div>
                        <h3 class="graph-title">Gym Activity Comparison</h3>
                        <p class="graph-description">
                            Monthly training days
                        </p>
                    </div>
                    <div class="graph-icon">◆</div>
                </div>

                <div class="chart-area">

<?php if ($canShowGym): ?>

                        <canvas id="gymComparisonChart"></canvas>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-state-title">Not enough data</div>
                            <div class="empty-state-text">
                                At least 10 active users are required.
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </article>

            <article class="graph-card">
                <div class="graph-header">
                    <div>
                        <h3 class="graph-title">Weight Change Comparison</h3>
                        <p class="graph-description">
                            Monthly weight change (%)
                        </p>
                    </div>
                    <div class="graph-icon">⚖</div>
                </div>

                <div class="chart-area">

<?php if ($canShowWeight): ?>

                        <canvas id="weightComparisonChart"></canvas>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-state-title">Comparison unavailable</div>
                            <div class="empty-state-text">
                                At least 10 users need two valid weight records.
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </article>
        </div>
    </section>

    <section class="analysis-section" aria-labelledby="group-methods">
        <h2 id="group-methods" class="section-title">Values &amp; calculation notes</h2>
        <div class="data-table-scroll">
            <table class="data-table">
                <caption>Comparison values (available without charts)</caption>
                <thead><tr><th scope="col">Metric</th><th scope="col">My progress</th><th scope="col">Group average</th></tr></thead>
                <tbody>
                    <tr><th scope="row">Recorded training days</th><td><?= $myGym === null ? '--' : h($myGym) ?></td><td><?= $canShowGym ? number_format((float)$gymAverage, 1) : '--' ?></td></tr>
                    <tr><th scope="row">Weight change</th><td><?= percentText($myWeight) ?></td><td><?= percentText($weightAverage) ?></td></tr>
                    <tr><th scope="row">Daily protein</th><td>--</td><td><?= $canShowProtein ? number_format((float)$proteinAverage, 1) . ' g' : '--' ?></td></tr>
                </tbody>
            </table>
        </div>
        <p class="section-description">
            Only records through today are included. The current month is incomplete.
            Active users have a weight, training, or food record in the selected period.
            Training counts distinct dates, not sessions; active users without training records count as zero recorded days.
            Weight change compares each user's first and last valid measurement, then averages those percentages.
            Protein is averaged over complete logged days for each user, then equally across eligible users.
            Days containing any unknown protein value are excluded; a recorded zero is included.
            Missing records do not imply no food or exercise. These are recording trends, not health targets.
        </p>
    </section>

    <p class="privacy-footer">
        Group averages are displayed only when the minimum participant
        threshold is met. No names, emails, or individual records are shown.
    </p>
</main>

<script>
const gymValues = <?= jsData($gymChartValues) ?>;
const weightValues = <?= jsData($weightChartValues) ?>;


function makeComparisonChart(id, values, title) {
    const canvas = document.getElementById(id);

    if (!canvas || values.length !== 2) return;
    if (typeof Chart === 'undefined') {
        const notice = document.createElement('p');
        notice.setAttribute('role', 'status');
        notice.textContent = 'Chart unavailable. See the comparison values below.';
        canvas.replaceWith(notice);
        return;
    }

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: ['My Progress', 'Group Average'],
            datasets: [{
                label: title,
                data: values,
                backgroundColor: [
                    '#C4B5FD',
                    '#7C3AED'
                ],
                borderRadius: 10,
                maxBarThickness: 34
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.raw === null
                                ? 'No records yet'
                                : context.raw;
                        }
                    }
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    grid: {
                        color: '#F0EBFA'
                    }
                },
                y: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });
}

makeComparisonChart(
    'gymComparisonChart',
    gymValues,
    'Gym visits'
);

makeComparisonChart(
    'weightComparisonChart',
    weightValues,
    'Weight change (%)'
);
</script>
</body>
</html>

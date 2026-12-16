<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/catalog_media.php';

// Login check
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../includes/db.php';

$userId = (int) $_SESSION['user_id'];
$errorMessage = '';

// HTML escape
function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Store selected from Add Nutrition
$allowedStores = [
    'FamilyMart',
    'LAWSON',
    '7-Eleven'
];

$store = $_SERVER['REQUEST_METHOD'] === 'POST' ? formValue('store') : ($_GET['store'] ?? '');

if (!in_array($store, $allowedStores, true)) {
    header('Location: add_nutrition.php');
    exit;
}

// Either filter can be used on its own.
$allowedLimits = [300, 400, 500, 600, 700, 800];
$calorieLimit = $_GET['calorie_limit'] ?? '';
$minProtein = $_GET['min_protein'] ?? '';
$validProtein = is_string($minProtein) && ($minProtein === '' || preg_match('/^[0-9]{1,6}(?:\.[0-9]{1,2})?$/D', $minProtein));
$validCalories = $calorieLimit === '' || in_array($calorieLimit, array_map('strval', $allowedLimits), true);
$hasFilter = $validProtein && $validCalories && ($minProtein !== '' || $calorieLimit !== '');
if (!$validProtein) {
    $errorMessage = 'Enter a minimum protein amount from 0 to 999999.99 g, with up to two decimal places.';
    $minProtein = '';
} elseif (!$validCalories) {
    $errorMessage = 'Choose a valid calorie limit.';
} elseif (!$hasFilter && isset($_GET['min_protein'])) {
    $errorMessage = 'Choose a calorie limit or enter a minimum protein amount.';
}

// Get logged-in user
$stmt = $pdo->prepare("
    SELECT name
    FROM users
    WHERE id = :user_id
");

$stmt->execute([
    ':user_id' => $userId
]);

$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    $_SESSION = [];
    session_regenerate_id(true);

    header('Location: login.php');
    exit;
}

$initial = mb_strtoupper(
    mb_substr($user['name'], 0, 1)
);

// Add selected product to nutrition history
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $productId = filter_var(
        formValue('product_id'),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($productId === false || $productId === null) {
        $errorMessage = 'Please select a valid product.';
    } else {

        // Check product belongs to selected store
        $stmt = $pdo->prepare("
            SELECT
                id,
                product_name,
                calories,
                protein,
                store
            FROM convenience_products
            WHERE id = :product_id
              AND store = :store
        ");

        $stmt->execute([
            ':product_id' => $productId,
            ':store' => $store
        ]);

        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            $errorMessage = 'The selected product was not found.';
        } elseif ($product['calories'] === null || (float) $product['calories'] < 0
            || ($product['protein'] !== null && (float) $product['protein'] < 0)) {
            $errorMessage = 'This product has missing or invalid nutrition values. Please use manual entry.';
        } else {

            // Save to logged-in user's nutrition records
            $insertStmt = $pdo->prepare("
                INSERT INTO nutrition_records
                (
                    user_id,
                    nutrition_date,
                    food_name,
                    calories,
                    protein,
                    source,
                    store,
                    product_id
                )
                VALUES
                (
                    :user_id,
                    :nutrition_date,
                    :food_name,
                    :calories,
                    :protein,
                    'convenience_store',
                    :store,
                    :product_id
                )
            ");

            $insertStmt->execute([
                ':user_id' => $userId,
                ':nutrition_date' => date('Y-m-d'),
                ':food_name' => $product['product_name'],
                ':calories' => $product['calories'],
                ':protein' => $product['protein'],
                ':store' => $product['store'],
                ':product_id' => $product['id']
            ]);

            $_SESSION['fittrack_success'] = 'Meal added from the product catalog.';
            header('Location: nutrition.php');
            exit;
        }
    }
}

// Search products
$products = [];

if ($hasFilter) {

    $conditions = '';
    $params = [':store' => $store];
    if ($calorieLimit !== '') {
        $conditions .= ' AND calories <= :calorie_limit';
        $params[':calorie_limit'] = $calorieLimit;
    }
    if ($minProtein !== '') {
        $conditions .= ' AND protein >= :min_protein';
        $params[':min_protein'] = $minProtein;
    }
    $order = $minProtein !== '' ? 'protein DESC, calories ASC' : 'calories DESC';

    $stmt = $pdo->prepare("
        SELECT
            id,
            category,
            product_name,
            price,
            calories,
            protein,
            fat,
            carbohydrates,
            salt,
            image_url,
            source_url,
            retrieved_at,
            serving_basis,
            availability_note
        FROM convenience_products
        WHERE store = :store
          AND calories >= 0
          AND (protein IS NULL OR protein >= 0)
          $conditions
        ORDER BY $order, product_name ASC
    ");

    $stmt->execute($params);

    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    // Each displayed product must have both an official image and source URL.
    $products = array_values(array_filter($products, fn($product) =>
        catalogUrl($product['image_url'] ?? null, $store, true) !== null
        && catalogUrl($product['source_url'] ?? null, $store) !== null
    ));
}

// Page descriptions
$storeDescriptions = [
    'FamilyMart' => 'Explore FamilyMart food products',
    'LAWSON' => 'Explore LAWSON food products',
    '7-Eleven' => 'Explore 7-Eleven food products'
];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title><?= e($store) ?> | FitTrack</title>

    <link
        rel="stylesheet"
        href="../public/css/convenience_store.css?v=6"
    >
    <link rel="stylesheet" href="../public/css/app-theme.css?v=9">
    <script src="../public/js/app-shell.js?v=2" defer></script>
</head>

<body class="fittrack-app app-convenience_store">
<?php
require_once __DIR__ . '/../includes/app_shell.php';
renderFittrackNavigation('convenience_store', $currentUser);
?>
<main class="main" id="main-content" tabindex="-1">

    <!-- Page Header -->
    <div class="page-header">

        <div class="page-header-text">

            <span class="eyebrow">
                CONVENIENCE STORE NUTRITION
            </span>

            <h1>
                <?= e($store) ?>
            </h1>

            <p>
                <?= e($storeDescriptions[$store]) ?>
                by protein and calories.
            </p>

        </div>

        <a
            href="add_nutrition.php"
            class="back-button"
        >
             Back to Add Nutrition
        </a>

    </div>

    <!-- Error Message -->
    <?php if ($errorMessage !== ''): ?>

        <div class="error-message" role="alert">
            <?= e($errorMessage) ?>
        </div>

    <?php endif; ?>

    <nav class="catalog-stores" aria-label="Switch convenience store">
        <?php foreach ($allowedStores as $chain): ?>
            <?php
            $query = ['store' => $chain];
            if ($hasFilter && $minProtein !== '') $query['min_protein'] = $minProtein;
            if ($hasFilter && $calorieLimit !== '') $query['calorie_limit'] = $calorieLimit;
            ?>
            <?php if ($chain === $store): ?>
                <span aria-current="true"><?= e($chain) ?></span>
            <?php else: ?>
                <a href="convenience_store.php?<?= e(http_build_query($query)) ?>"><?= e($chain) ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <!-- Product filters -->
    <section class="filter-card">

        <div class="card-heading">

            <div class="heading-icon">
                ◈
            </div>

            <div>

                <h2>Find Products</h2>

                <p>
                    Set a minimum protein amount, a calorie limit, or both. Protein searches show the highest-protein products first.
                </p>

            </div>

        </div>

        <form
            method="GET"
            action="convenience_store.php"
            class="filter-form"
        >

            <!-- Keep selected store -->
            <input
                type="hidden"
                name="store"
                value="<?= e($store) ?>"
            >

            <div class="form-group product-search-field">
                <label for="min_protein">Minimum Protein (g)</label>
                <input type="number" id="min_protein" name="min_protein" min="0" max="999999.99" step="0.01" inputmode="decimal" value="<?= e($minProtein) ?>" placeholder="e.g. 20">
            </div>

            <div class="form-group">

                <label for="calorie_limit">
                    Maximum Calories
                </label>

                <select
                    id="calorie_limit"
                    name="calorie_limit"
                >

                    <option value="">
                        No calorie limit
                    </option>

                    <?php foreach ($allowedLimits as $limit): ?>

                        <option
                            value="<?= $limit ?>"
                            <?= $calorieLimit === (string) $limit
                                ? 'selected'
                                : '' ?>
                        >
                            <?= $limit ?> kcal or less
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <button
                type="submit"
                class="filter-button"
            >
                Show Products
            </button>

        </form>

    </section>

    <!-- Product Results -->
    <?php if ($hasFilter): ?>

        <section class="product-card">

            <div class="results-heading">

                <div>

                    <span class="eyebrow">
                        FOOD DISCOVERY
                    </span>

                    <h2>
                        Matching Products
                    </h2>

                    <?php if ($minProtein !== ''): ?>
                        <p class="search-context"><?= e($minProtein) ?> g protein or more · <a href="convenience_store.php?<?= e(http_build_query(['store'=>$store,'calorie_limit'=>$calorieLimit])) ?>">Clear protein filter</a></p>
                    <?php endif; ?>
                    <p>
                        <?= $calorieLimit !== '' ? e($calorieLimit) . ' kcal or less' : 'No calorie limit' ?>
                        · <?= e($store) ?> · Official products with photos
                    </p>

                </div>

                <span class="product-count">
                    <?= count($products) ?> products
                </span>

            </div>

            <?php if (empty($products)): ?>

                <div class="empty-products">

                    <div class="empty-icon">
                        ◈
                    </div>

                    <h3>
                        No products found
                    </h3>

                    <p>
                        Switch stores above to try the same filters, or adjust your protein or calorie limit.
                    </p>

                </div>

            <?php else: ?>

                <div class="product-grid">

                    <?php foreach ($products as $product): ?>

                        <article class="product-item">

                            <div class="product-top">

                                <span class="product-category">
                                    <?= e(
                                        $product['category'] ?? 'Food'
                                    ) ?>
                                </span>

                                <span class="product-calorie">
                                    <?= number_format(
                                        (float) $product['calories'],
                                        1
                                    ) ?>
                                    kcal
                                </span>

                            </div>

                            <?php $photo = catalogUrl($product['image_url'] ?? null, $store, true); ?>
                            <div class="product-photo">
                                <span class="product-photo-placeholder" <?= $photo ? 'hidden' : '' ?>>Photo unavailable</span>
                                <?php if ($photo): ?>
                                    <img src="<?= e($photo) ?>" alt="<?= e($product['product_name']) ?>"
                                         width="320" height="220" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                         onerror="this.hidden=true;this.previousElementSibling.hidden=false;">
                                <?php endif; ?>
                            </div>

                            <h3 class="product-name">
                                <?= e($product['product_name']) ?>
                            </h3>

                            <div class="product-details">

                                <!-- Price -->
                                <div>

                                    <span>
                                        PRICE
                                    </span>

                                    <strong>
                                        <?= $product['price'] !== null ? e($product['price']) : '—' ?>
                                    </strong>

                                </div>

                                <!-- Protein -->
                                <div>

                                    <span>
                                        PROTEIN
                                    </span>

                                    <strong>
                                        <?= $product['protein'] !== null
                                            ? number_format(
                                                (float) $product['protein'],
                                                1
                                            ) . ' g'
                                            : '—' ?>
                                    </strong>

                                </div>

                                <!-- Fat -->
                                <div>

                                    <span>
                                        FAT
                                    </span>

                                    <strong>
                                        <?= $product['fat'] !== null
                                            ? number_format(
                                                (float) $product['fat'],
                                                1
                                            ) . ' g'
                                            : '—' ?>
                                    </strong>

                                </div>

                                <!-- Carbs -->
                                <div>

                                    <span>
                                        CARBS
                                    </span>

                                    <strong>
                                        <?= $product['carbohydrates'] !== null
                                            ? number_format(
                                                (float) $product['carbohydrates'],
                                                1
                                            ) . ' g'
                                            : '—' ?>
                                    </strong>

                                </div>

                            </div>

                            <?php $source = catalogUrl($product['source_url'] ?? null, $store); ?>
                            <?php if ($product['serving_basis'] ?? null): ?>
                                <p class="product-source-note"><?= e($product['serving_basis']) ?></p>
                            <?php endif; ?>
                            <?php if ($product['availability_note'] ?? null): ?>
                                <details class="product-availability"><summary>Availability &amp; product notes</summary><p><?= e($product['availability_note']) ?></p></details>
                            <?php endif; ?>
                            <?php if ($source): ?>
                                <a class="product-source-link" href="<?= e($source) ?>" target="_blank" rel="noopener noreferrer">Official product information </a>
                            <?php endif; ?>

                            <!-- Add to Meal -->
                            <form
                                method="POST"
                                action="convenience_store.php"
                                class="add-meal-form"
                            >
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

                                <input
                                    type="hidden"
                                    name="store"
                                    value="<?= e($store) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="product_id"
                                    value="<?= (int) $product['id'] ?>"
                                >

                                <button
                                    type="submit"
                                    name="add_to_meal"
                                    value="1"
                                    class="add-button"
                                >
                                    + Add to Meal
                                </button>

                            </form>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

    <?php else: ?>

        <!-- Before selecting a calorie limit -->
        <section class="welcome-card">

            <div class="welcome-icon">
                ◈
            </div>

            <h2>
                Find Your Next Meal
            </h2>

            <p>
                Enter a protein minimum or select a calorie limit to discover
                products from <?= e($store) ?>.
            </p>

        </section>

    <?php endif; ?>

    <p class="bottom-note">
         Selected products are added to your
        personal nutrition history for today, using one catalog serving per click.
        Check the package for serving size and current values; use manual entry for a different amount.
    </p>

</main>



</body>
</html>

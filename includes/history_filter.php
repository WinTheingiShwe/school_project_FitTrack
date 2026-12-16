<?php
// Empty means all months; null denotes malformed input.
function recordHistoryMonth($value): ?string {
    if ($value === '') return '';
    if (!is_string($value) || !preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $value) || substr($value, 0, 4) === '0000') return null;
    return $value;
}
function nutritionHistoryUrl(string $month): string {
    return 'nutrition.php' . ($month !== '' ? '?month=' . rawurlencode($month) : '');
}

function nutritionHistoryMonth($value): ?string { return recordHistoryMonth($value); }

// New meals use a validated date. Keep today's overview visible for same-day entries.
function newMealHistoryUrl(string $mealDate, string $today): string {
    if ($mealDate === $today) return nutritionHistoryUrl('');
    $month = substr($mealDate, 0, 7);
    return nutritionHistoryUrl($month === substr($today, 0, 7) ? '' : $month) . '#meal-' . $mealDate;
}

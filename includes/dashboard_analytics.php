<?php

/** Build calendar-aligned series. Missing measurements stay null, never zero. */
function buildDashboardAnalytics(array $weights, array $training, array $nutrition, DateTimeImmutable $start, DateTimeImmutable $today): array
{
    $days = (int) $start->format('t');
    $weightByDate = array_column($weights, 'weight', 'record_date');
    $nutritionByDate = array_column($nutrition, null, 'nutrition_date');
    $trainingByDate = [];
    $minutes = 0;
    $timedSessions = 0;
    $weeklyMinutes = array_fill(0, (int) ceil($days / 7), null);
    foreach ($training as $record) {
        $trainingByDate[$record['training_date']] = true;
        if ($record['duration'] !== null) {
            $value = (int) $record['duration'];
            $minutes += $value;
            $timedSessions++;
            $week = intdiv((int) substr($record['training_date'], 8, 2) - 1, 7);
            $weeklyMinutes[$week] = ($weeklyMinutes[$week] ?? 0) + $value;
        }
    }

    $result = ['labels' => [], 'weights' => [], 'movingAverage' => [], 'calories' => [], 'protein' => [], 'coverage' => []];
    $eligibleDays = 0;
    $loggedDays = 0;
    for ($day = 1; $day <= $days; $day++) {
        $date = $start->setDate((int) $start->format('Y'), (int) $start->format('n'), $day);
        $key = $date->format('Y-m-d');
        $result['labels'][] = $date->format('M j');
        $result['weights'][] = isset($weightByDate[$key]) ? (float) $weightByDate[$key] : null;
        $window = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $windowKey = $date->modify("-{$offset} days")->format('Y-m-d');
            if (isset($weightByDate[$windowKey])) {
                $window[] = (float) $weightByDate[$windowKey];
            }
        }
        $result['movingAverage'][] = $date <= $today && count($window) >= 2 ? round(array_sum($window) / count($window), 2) : null;
        $meal = $nutritionByDate[$key] ?? null;
        $result['calories'][] = $meal !== null ? (float) $meal['total_calories'] : null;
        $result['protein'][] = $meal !== null && $meal['total_protein'] !== null ? (float) $meal['total_protein'] : null;
        $count = (int) isset($weightByDate[$key]) + (int) isset($trainingByDate[$key]) + (int) ($meal !== null);
        $eligible = $date <= $today;
        $eligibleDays += (int) $eligible;
        $loggedDays += (int) ($eligible && $count > 0);
        $result['coverage'][] = ['day' => $day, 'count' => $count, 'future' => !$eligible];
    }
    $result['eligibleDays'] = $eligibleDays;
    $result['loggedDays'] = $loggedDays;
    $result['coveragePercent'] = $eligibleDays > 0 ? (int) round(100 * $loggedDays / $eligibleDays) : null;
    $result['minutes'] = $minutes;
    $result['timedSessions'] = $timedSessions;
    $result['averageMinutes'] = $timedSessions > 0 ? round($minutes / $timedSessions, 1) : null;
    $result['weeklyMinutes'] = $weeklyMinutes;
    $result['weekLabels'] = [];
    for ($first = 1; $first <= $days; $first += 7) {
        $result['weekLabels'][] = $first . '–' . min($first + 6, $days);
    }
    return $result;
}

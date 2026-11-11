(() => {
    'use strict';
    const status = document.getElementById('chart-status');
    if (typeof Chart === 'undefined') {
        status.textContent = 'Charts could not load. You can still view the daily data table above.';
        return;
    }
    const data = JSON.parse(document.getElementById('dashboard-data').textContent);
    Chart.defaults.color = '#6b617e';
    Chart.defaults.font.family = "'Segoe UI', Arial, sans-serif";
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const options = () => ({
        responsive: true,
        maintainAspectRatio: false,
        animation: reducedMotion ? false : { duration: 350 },
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 16 } } },
        scales: {
            x: { grid: { display: false }, ticks: { maxTicksLimit: 8, maxRotation: 0 } },
            y: { grid: { color: '#eee8f5' } }
        }
    });
    function draw(id, description, config) {
        const canvas = document.getElementById(id);
        if (!canvas) return;
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', description + '. Daily values and calculation notes are available below the charts.');
        new Chart(canvas, config);
    }
    const weightOptions = options();
    weightOptions.scales.y.title = { display: true, text: 'Weight (kg)' };
    const weightSets = [
        { label: 'Daily weight (kg)', data: data.weights, borderColor: '#b6a3d8', backgroundColor: '#b6a3d8', borderWidth: 1.5, pointRadius: 3, spanGaps: false },
        { label: '7-day average (kg)', data: data.movingAverage, borderColor: '#7c3aed', backgroundColor: '#7c3aed', borderWidth: 3, pointRadius: 0, spanGaps: false }
    ];
    if (data.goalWeight !== null) {
        weightSets.push({ label: 'Goal (kg)', data: data.labels.map(() => data.goalWeight), borderColor: '#148577', backgroundColor: '#148577', borderDash: [6, 5], borderWidth: 2, pointRadius: 0 });
    }
    draw('weightChart', 'Daily weight with trailing seven-day average and goal', {
        type: 'line', data: { labels: data.labels, datasets: weightSets }, options: weightOptions
    });
    const gymOptions = options();
    gymOptions.scales.x.title = { display: true, text: 'Days of selected month' };
    gymOptions.scales.y = { beginAtZero: true, title: { display: true, text: 'Training days' }, ticks: { precision: 0 }, grid: { color: '#eee8f5' } };
    gymOptions.scales.minutes = { position: 'right', beginAtZero: true, title: { display: true, text: 'Minutes' }, grid: { drawOnChartArea: false } };
    draw('gymChart', 'Weekly training days and recorded duration', {
        type: 'bar', data: { labels: data.weekLabels, datasets: [
            { label: 'Training days', data: data.gymWeekly, backgroundColor: '#c4b5fd', borderRadius: 6, maxBarThickness: 36 },
            { label: 'Minutes', data: data.weeklyMinutes, type: 'line', yAxisID: 'minutes', borderColor: '#148577', backgroundColor: '#148577', borderWidth: 2, pointRadius: 4, spanGaps: false }
        ] }, options: gymOptions
    });
    const nutritionOptions = options();
    nutritionOptions.scales.y = { beginAtZero: true, title: { display: true, text: 'Calories (kcal)' }, grid: { color: '#eee8f5' } };
    nutritionOptions.scales.protein = { position: 'right', beginAtZero: true, title: { display: true, text: 'Protein (g)' }, grid: { drawOnChartArea: false } };
    draw('calorieChart', 'Daily calories and protein on separate labeled axes', {
        type: 'bar', data: { labels: data.labels, datasets: [
            { label: 'Calories (kcal)', data: data.calories, backgroundColor: '#b69aee', borderRadius: 4, maxBarThickness: 24 },
            { label: 'Protein (g)', data: data.protein, type: 'line', yAxisID: 'protein', borderColor: '#148577', backgroundColor: '#148577', borderWidth: 2, pointRadius: 3, spanGaps: false }
        ] }, options: nutritionOptions
    });
})();

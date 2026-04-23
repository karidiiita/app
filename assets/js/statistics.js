/**
 * MindFlow - Статистика и диаграммы
 * Все графики генерируются из реальных данных БД
 */

document.addEventListener('DOMContentLoaded', () => {
    if (typeof chartData === 'undefined') return;

    initAccuracyDistributionChart();
    initAccuracyTrendChart(7); // Default to 7 days
    initCategoryDistributionChart();
    initTestsByCategoryChart();
    initWeekActivityChart();
    initCategoryProgressChart();

    // Add event listeners for period toggle
    const periodBtns = document.querySelectorAll('.period-btn');
    periodBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const period = parseInt(this.getAttribute('data-period'));
            
            // Update active button
            periodBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            
            // Update period text
            const periodText = document.getElementById('trendPeriodText');
            if (periodText) {
                periodText.textContent = `(${period} дней)`;
            }
            
            // Reinitialize chart with new period
            initAccuracyTrendChart(period);
        });
    });
});

// 1. Гистограмма распределения точности
function initAccuracyDistributionChart() {
    const ctx = document.getElementById('accuracyDistributionChart');
    if (!ctx || !chartData.accuracyDistribution.length) return;

    const labels = chartData.accuracyDistribution.map(d => d.range);
    const data = chartData.accuracyDistribution.map(d => d.count);

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Количество тестов',
                data: data,
                backgroundColor: [
                    '#fca5a5',
                    '#fcd34d',
                    '#86d3d4',
                    '#a8e6cf',
                    '#27ae60',
                ],
                borderRadius: 4,
                borderWidth: 0,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: 'y',
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    padding: 12,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(context) {
                            return context.parsed.x + ' тестов';
                        },
                    },
                },
            },
            scales: {
                x: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)',
                    },
                    ticks: {
                        font: { size: 11 },
                    },
                },
                y: {
                    grid: {
                        display: false,
                    },
                    ticks: {
                        font: { size: 11 },
                    },
                },
            },
        },
    });
}

// 2. Тренд точности за последние 7 дней
function initAccuracyTrendChart(period = 7) {
    const ctx = document.getElementById('accuracyTrendChart');
    if (!ctx) return;

    // Destroy existing chart if it exists
    if (window.accuracyTrendChartInstance) {
        window.accuracyTrendChartInstance.destroy();
    }

    // Update chart card size based on period
    const chartCard = ctx.closest('.chart-card');
    if (period === 14) {
        chartCard.classList.add('chart-card-large');
    } else {
        chartCard.classList.remove('chart-card-large');
    }

    // Select data and styling based on period
    const dataKey = period === 7 ? 'accuracyTrend' : 'detailedTrend';
    const chartDataSelected = chartData[dataKey];
    
    if (!chartDataSelected || !chartDataSelected.length) return;

    const labels = chartDataSelected.map(d => d.date);
    const accuracyData = chartDataSelected.map(d => d.accuracy);
    const testCounts = chartDataSelected.map(d => d.tests);

    // Different styling for 14-day view
    const isDetailed = period === 14;
    const barFill = isDetailed;
    const barBackgroundColor = isDetailed ? 'rgba(232, 111, 88, 0.2)' : 'rgba(232, 111, 88, 0.1)';
    const barBorderWidth = isDetailed ? 2 : 2;

    window.accuracyTrendChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Средняя точность',
                    data: accuracyData,
                    borderColor: '#86d3d4',
                    backgroundColor: 'rgba(134, 211, 212, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    yAxisID: 'y',
                },
                {
                    label: 'Количество тестов',
                    data: testCounts,
                    borderColor: '#e86f58',
                    backgroundColor: barBackgroundColor,
                    borderWidth: barBorderWidth,
                    fill: barFill,
                    tension: 0.4,
                    yAxisID: 'y1',
                    type: 'bar',
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    padding: 12,
                    cornerRadius: 8,
                },
            },
            scales: {
                x: {
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)',
                    },
                    ticks: {
                        font: { size: 11 },
                    },
                },
                y: {
                    type: 'linear',
                    display: true,
                    position: 'left',
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)',
                    },
                    ticks: {
                        font: { size: 11 },
                        callback: function(value) {
                            return value + '%';
                        },
                    },
                    title: {
                        display: true,
                        text: 'Точность (%)',
                        font: { size: 12 },
                    },
                },
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    grid: {
                        drawOnChartArea: false,
                    },
                    ticks: {
                        font: { size: 11 },
                    },
                    title: {
                        display: true,
                        text: 'Количество',
                        font: { size: 12 },
                    },
                },
            },
        },
    });
}

// 7. Скорость обучения (TOP 5 карт)


// 8. Активность по дням недели
function initWeekActivityChart() {
    const ctx = document.getElementById('weekActivityChart');
    if (!ctx || !chartData.weekActivity || !chartData.weekActivity.length) return;

    const labels = chartData.weekActivity.map(d => d.day);
    const testCounts = chartData.weekActivity.map(d => d.tests);
    const accuracies = chartData.weekActivity.map(d => d.accuracy);

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Количество тестов',
                    data: testCounts,
                    backgroundColor: '#86d3d4',
                    borderRadius: 4,
                    borderWidth: 0,
                    yAxisID: 'y',
                },
                {
                    label: 'Средняя точность',
                    data: accuracies,
                    backgroundColor: '#f3be42',
                    borderRadius: 4,
                    borderWidth: 0,
                    yAxisID: 'y1',
                    type: 'line',
                    borderColor: '#f3be42',
                    borderWidth: 2,
                    fill: false,
                    tension: 0.4,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    padding: 12,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(context) {
                            if (context.dataset.label === 'Количество тестов') {
                                return context.dataset.label + ': ' + context.parsed.y + ' тестов';
                            } else {
                                return context.dataset.label + ': ' + context.parsed.y + '%';
                            }
                        },
                    },
                },
            },
            scales: {
                x: {
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)',
                    },
                    ticks: {
                        font: { size: 11 },
                    },
                },
                y: {
                    type: 'linear',
                    display: true,
                    position: 'left',
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)',
                    },
                    ticks: {
                        font: { size: 11 },
                    },
                    title: {
                        display: true,
                        text: 'Тесты',
                        font: { size: 12 },
                    },
                },
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    grid: {
                        drawOnChartArea: false,
                    },
                    ticks: {
                        font: { size: 11 },
                        callback: function(value) {
                            return value + '%';
                        },
                    },
                    title: {
                        display: true,
                        text: 'Точность',
                        font: { size: 12 },
                    },
                },
            },
        },
    });
}

// 9. Прогресс по категориям
function initCategoryProgressChart() {
    const ctx = document.getElementById('categoryProgressChart');
    if (!ctx || !chartData.categoryProgress || !chartData.categoryProgress.length) return;

    const labels = chartData.categoryProgress.map(d => d.category);
    const newData = chartData.categoryProgress.map(d => d.new);
    const learningData = chartData.categoryProgress.map(d => d.learning);
    const learnedData = chartData.categoryProgress.map(d => d.learned);

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Новые',
                    data: newData,
                    backgroundColor: '#95a5a6',
                    borderRadius: 4,
                    borderWidth: 0,
                },
                {
                    label: 'В процессе',
                    data: learningData,
                    backgroundColor: '#86d3d4',
                    borderRadius: 4,
                    borderWidth: 0,
                },
                {
                    label: 'Выучено',
                    data: learnedData,
                    backgroundColor: '#27ae60',
                    borderRadius: 4,
                    borderWidth: 0,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    padding: 12,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(context) {
                            return context.dataset.label + ': ' + context.parsed.y;
                        },
                    },
                },
            },
            scales: {
                x: {
                    stacked: true,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)',
                    },
                    ticks: {
                        font: { size: 11 },
                    },
                },
                y: {
                    stacked: true,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)',
                    },
                    ticks: {
                        font: { size: 11 },
                    },
                },
            },
        },
    });
}

// 3. Распределение карт по категориям
    const ctx = document.getElementById('detailedTrendChart');
// 3. Распределение карт по категориям
function initCategoryDistributionChart() {
    const ctx = document.getElementById('categoryDistributionChart');
    if (!ctx || !chartData.categoryDistribution.length) return;

    const labels = chartData.categoryDistribution.map(d => d.label);
    const data = chartData.categoryDistribution.map(d => d.count);
    const colors = chartData.categoryDistribution.map(d => d.color);

    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: labels,
            datasets: [{
                data: data,
                backgroundColor: colors,
                borderWidth: 0,
                hoverOffset: 8,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '65%',
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    padding: 12,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(context) {
                            return context.label + ': ' + context.parsed + ' карт';
                        },
                    },
                },
            },
        },
    });
}

// 4. Тесты по категориям
function initTestsByCategoryChart() {
    const ctx = document.getElementById('testsByCategoryChart');
    if (!ctx || !chartData.testsByCategory.length) return;

    const labels = chartData.testsByCategory.map(d => d.category);
    const testCounts = chartData.testsByCategory.map(d => d.tests);
    const accuracies = chartData.testsByCategory.map(d => d.accuracy);

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Количество тестов',
                    data: testCounts,
                    backgroundColor: '#86d3d4',
                    borderRadius: 4,
                    borderWidth: 0,
                    yAxisID: 'y',
                },
                {
                    label: 'Средняя точность',
                    data: accuracies,
                    backgroundColor: '#e86f58',
                    borderRadius: 4,
                    borderWidth: 0,
                    yAxisID: 'y1',
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    padding: 12,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(context) {
                            if (context.datasetIndex === 0) {
                                return context.dataset.label + ': ' + context.parsed.y + ' тестов';
                            } else {
                                return context.dataset.label + ': ' + context.parsed.y + '%';
                            }
                        },
                    },
                },
            },
            scales: {
                x: {
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)',
                    },
                    ticks: {
                        font: { size: 11 },
                    },
                },
                y: {
                    type: 'linear',
                    display: true,
                    position: 'left',
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)',
                    },
                    ticks: {
                        font: { size: 11 },
                    },
                    title: {
                        display: true,
                        text: 'Количество тестов',
                        font: { size: 12 },
                    },
                },
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    grid: {
                        drawOnChartArea: false,
                    },
                    ticks: {
                        font: { size: 11 },
                        callback: function(value) {
                            return value + '%';
                        },
                    },
                    title: {
                        display: true,
                        text: 'Средняя точность',
                        font: { size: 12 },
                    },
                },
            },
        },
    });
}




// Функции для детальной информации по картам
function showMapDetail(row) {
    const modal = document.getElementById('mapDetailModal');
    const title = row.getAttribute('data-map-title');
    const category = row.getAttribute('data-map-category');
    const description = row.getAttribute('data-map-description');
    const testCount = row.getAttribute('data-test-count');
    const avgAccuracy = row.getAttribute('data-avg-accuracy');
    const createdAt = row.getAttribute('data-created-at');
    const updatedAt = row.getAttribute('data-updated-at');

    document.getElementById('mapDetailTitle').textContent = title || 'Карта без названия';
    document.getElementById('detailTitle').textContent = title || 'Карта без названия';
    document.getElementById('detailCategory').textContent = category || 'Без категории';
    document.getElementById('detailDescription').textContent = description || 'Описание отсутствует';
    document.getElementById('detailTestCount').textContent = testCount;
    document.getElementById('detailAvgAccuracy').textContent = avgAccuracy + '%';
    document.getElementById('detailCreated').textContent = new Date(createdAt).toLocaleDateString('ru-RU');
    document.getElementById('detailUpdated').textContent = new Date(updatedAt).toLocaleDateString('ru-RU');

    modal.style.display = 'block';
}

function closeMapDetailModal() {
    document.getElementById('mapDetailModal').style.display = 'none';
}

// Закрытие модального окна при клике вне его
window.onclick = function(event) {
    const modal = document.getElementById('mapDetailModal');
    if (event.target == modal) {
        modal.style.display = 'none';
    }
}

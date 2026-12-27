import Chart from 'chart.js/auto';

const canvas = document.getElementById('feedback-distribution-chart');

if (canvas) {
    const distribution = JSON.parse(canvas.dataset.distribution ?? '[]');

    const labels = distribution.map((row) => `${row.rating} ★`);
    const counts = distribution.map((row) => Number(row.count ?? 0));
    const percentages = distribution.map((row) => Number(row.percentage ?? 0));

    const barColors = [
        '#0F766E', // 5 stars — deep teal
        '#2AB3A6', // 4 stars — brand teal
        '#4A9EE5', // 3 stars — sky
        '#F7C948', // 2 stars — amber
        '#F49D6E', // 1 star  — coral
    ];

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'Responses',
                    data: counts,
                    backgroundColor: barColors,
                    borderRadius: 999,
                    borderSkipped: false,
                    barThickness: 18,
                },
            ],
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label(context) {
                            const idx = context.dataIndex;
                            const count = counts[idx] ?? 0;
                            const pct = percentages[idx] ?? 0;

                            return `${count} response${count === 1 ? '' : 's'} (${pct}%)`;
                        },
                    },
                },
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0,
                        color: '#64748B',
                        font: { family: '"Plus Jakarta Sans", sans-serif', size: 11 },
                    },
                    grid: { color: '#E2ECEB' },
                    border: { display: false },
                },
                y: {
                    ticks: {
                        color: '#18212D',
                        font: { family: '"Plus Jakarta Sans", sans-serif', size: 12, weight: '600' },
                    },
                    grid: { display: false },
                    border: { display: false },
                },
            },
        },
    });
}

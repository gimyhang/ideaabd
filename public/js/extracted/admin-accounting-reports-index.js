document.addEventListener('DOMContentLoaded', function () {
    if (window.Chart) {
        Chart.defaults.font.family = 'inherit';
        Chart.defaults.color = '#64748b';
        Chart.defaults.plugins.tooltip.backgroundColor = '#0f172a';
        Chart.defaults.plugins.tooltip.cornerRadius = 12;
        Chart.defaults.plugins.tooltip.padding = 12;
        Chart.defaults.plugins.legend.labels.usePointStyle = true;
        Chart.defaults.elements.line.borderCapStyle = 'round';
    }
    // 1. Interactive Trend Chart
    const trendData = window.__REPORT_CFG__?.trendData || [];
    const labels = trendData.map(d => d.label);
    const incomeSeries = trendData.map(d => d.income || 0);
    const productionSeries = trendData.map(d => d.production || 0);
    const expenseSeries = trendData.map(d => d.expense || 0);
    const profitSeries = trendData.map(d => d.profit || 0);

    const ctx = document.getElementById('financialAnalyticsChart');
    if (ctx && labels.length > 0) {
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Revenue',
                        data: incomeSeries,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.08)',
                        fill: true,
                        tension: 0.35,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        borderWidth: 2
                    },
                    {
                        label: 'Production',
                        data: productionSeries,
                        borderColor: '#f59e0b',
                        backgroundColor: 'transparent',
                        borderDash: [4, 4],
                        tension: 0.35,
                        pointRadius: 2.5,
                        pointHoverRadius: 4,
                        borderWidth: 2
                    },
                    {
                        label: 'Expense',
                        data: expenseSeries,
                        borderColor: '#ef4444',
                        backgroundColor: 'transparent',
                        tension: 0.35,
                        pointRadius: 2.5,
                        pointHoverRadius: 4,
                        borderWidth: 2
                    },
                    {
                        label: 'Profit',
                        data: profitSeries,
                        borderColor: '#0284c7',
                        backgroundColor: 'transparent',
                        tension: 0.35,
                        pointRadius: 2.5,
                        pointHoverRadius: 4,
                        borderWidth: 2
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                    mode: 'index'
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.dataset.label + ': ৳' + Number(context.raw).toLocaleString('en-US', {minimumFractionDigits: 2});
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false }
                    },
                    y: {
                        grid: { color: 'rgba(0, 0, 0, 0.05)' },
                        ticks: {
                            callback: function(value) {
                                if (Math.abs(value) >= 1000) {
                                    return '৳' + (value / 1000) + 'k';
                                }
                                return '৳' + value;
                            }
                        }
                    }
                }
            }
        });
    }

    // 2. Client-side Live Search on Transactions Table
    const searchInput = document.getElementById('trxTableSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const filter = this.value.toLowerCase().trim();
            const rows = document.querySelectorAll('#trxTable tbody tr.trx-row');
            let visibleCount = 0;

            rows.forEach(function (row) {
                const text = row.textContent.toLowerCase();
                if (text.includes(filter)) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            const badge = document.getElementById('trxCountBadge');
            if (badge) {
                badge.textContent = visibleCount;
            }
        });
    }
});

// CSV Export Function
function exportReportToCSV() {
    const table = document.getElementById('trxTable');
    if (!table) return;

    let csv = [];
    const rows = table.querySelectorAll('tr');

    rows.forEach(row => {
        if (row.style.display === 'none') return;
        const cols = row.querySelectorAll('th, td');
        let rowData = [];
        cols.forEach(col => {
            let text = col.innerText.replace(/(\r\n|\n|\r)/gm, ' ').replace(/\s+/g, ' ').trim();
            text = text.replace(/"/g, '""');
            rowData.push('"' + text + '"');
        });
        if (rowData.length > 0) {
            csv.push(rowData.join(','));
        }
    });

    const csvFile = new Blob(["\uFEFF" + csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const downloadLink = document.createElement('a');
    downloadLink.download = (window.__REPORT_CFG__?.filename || "financial-report.csv");
    downloadLink.href = window.URL.createObjectURL(csvFile);
    downloadLink.style.display = 'none';
    document.body.appendChild(downloadLink);
    downloadLink.click();
    document.body.removeChild(downloadLink);
}
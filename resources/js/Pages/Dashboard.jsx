import React, { useEffect } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import Chart from 'chart.js/auto';

const colors = {
    ink: '#171717',
    gold: '#ffb000',
    amber: '#d4ad45',
    gray: '#8c867a',
    blue: '#4f81bd',
};

/** One colour per workflow status (same order as the statuses list from the server). */
const STATUS_COLORS = {
    new: '#ffb000', returned: '#d9620b', under_review: '#4f81bd', under_investigation: '#7b5ea7',
    actions_in_progress: '#d4ad45', pending_approval: '#2a9d8f', closed: '#171717', rejected: '#8c867a',
};

const detailLabels = {
    id: 'hseDashboardLabels',
    afterDatasetsDraw(chart) {
        const { ctx, chartArea } = chart;
        if (!chartArea) return;

        ctx.save();
        ctx.font = '700 11px Tajawal, Segoe UI, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';

        chart.data.datasets.forEach((dataset, datasetIndex) => {
            const meta = chart.getDatasetMeta(datasetIndex);
            const values = dataset.data.map((value) => Number(value || 0));
            const total = values.reduce((sum, value) => sum + value, 0);

            meta.data.forEach((element, index) => {
                const value = values[index];
                if (!value || !total) return;

                // Short label ("3 · 60%") so it fits inside the ring; the exact share is in the tooltip.
                const label = `${new Intl.NumberFormat().format(value)} · ${Math.round((value / total) * 100)}%`;
                if (chart.config.type === 'bar') {
                    ctx.fillStyle = colors.ink;
                    if (chart.options.indexAxis === 'y') {
                        // Horizontal bars: the label sits just past the end of the bar.
                        const reversed = chart.options.scales?.x?.reverse;
                        ctx.textAlign = reversed ? 'right' : 'left';
                        ctx.fillText(label, element.x + (reversed ? -8 : 8), element.y);
                        ctx.textAlign = 'center';
                        return;
                    }
                    const position = element.tooltipPosition();
                    ctx.fillText(label, position.x, Math.max(chartArea.top + 10, position.y - 13));
                    return;
                }

                if ((element.circumference / (Math.PI * 2)) < 0.075) return;
                const middle = (element.startAngle + element.endAngle) / 2;
                // Middle of the ring's thickness (labels used to sit near the outer edge and get cut off).
                const radius = (element.innerRadius + element.outerRadius) / 2;
                const segmentColor = Array.isArray(dataset.backgroundColor)
                    ? dataset.backgroundColor[index]
                    : dataset.backgroundColor;
                ctx.fillStyle = [colors.gold, colors.amber, '#ffcf59', '#c49a36'].includes(segmentColor)
                    ? colors.ink
                    : '#fff';
                ctx.fillText(label, element.x + Math.cos(middle) * radius, element.y + Math.sin(middle) * radius);
            });
        });

        ctx.restore();
    },
};

function buildDoughnut(canvasId, labels, values, palette) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return null;

    return new Chart(canvas, {
        type: 'doughnut',
        data: {
            labels,
            datasets: [{
                data: values,
                backgroundColor: palette,
                borderColor: '#fff',
                borderWidth: 3,
                hoverOffset: 5,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '52%',
            // Room around the ring so the labels and the hover offset are never clipped by the canvas edge.
            layout: { padding: 14 },
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        boxWidth: 8,
                        padding: 14,
                        color: '#554d3d',
                        font: { family: 'Tajawal, Segoe UI, sans-serif', size: 11 },
                    },
                },
            },
        },
        plugins: [detailLabels],
    });
}

/** Green → yellow → orange → red, the same as the analytics page. */
const RISK_COLORS = ['#2e7d32', '#ffb000', '#d9620b', '#c62828'];

function buildRiskBars(canvasId, labels, values) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return null;

    return new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                data: values,
                backgroundColor: RISK_COLORS,
                borderRadius: 7,
                maxBarThickness: 46,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true },
            },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eeeae2' } },
                x: { grid: { display: false } },
            },
        },
        plugins: [detailLabels],
    });
}

/**
 * Reports per workflow stage as horizontal bars, in workflow order, leaving out empty stages.
 * In Arabic the bars grow from the right. Clicking a bar opens the report list for that stage.
 */
function buildStatusBars(canvasId, statuses, labels, values, rtl, onPick) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return null;

    return new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                data: values,
                backgroundColor: statuses.map((s) => STATUS_COLORS[s] || colors.gray),
                borderRadius: 6,
                maxBarThickness: 26,
            }],
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            // Space past the longest bar for its "3 · 60%" label.
            layout: { padding: rtl ? { left: 64 } : { right: 64 } },
            onClick: (_event, elements) => elements.length && onPick(statuses[elements[0].index]),
            onHover: (event, elements) => { event.native.target.style.cursor = elements.length ? 'pointer' : 'default'; },
            plugins: { legend: { display: false }, tooltip: { enabled: true, rtl } },
            scales: {
                x: { beginAtZero: true, reverse: rtl, ticks: { precision: 0 }, grid: { color: '#eeeae2' } },
                y: {
                    position: rtl ? 'right' : 'left',
                    grid: { display: false },
                    ticks: { color: '#3b362d', font: { family: 'Tajawal, Segoe UI, sans-serif', size: 12, weight: '700' } },
                },
            },
        },
        plugins: [detailLabels],
    });
}

export default function Dashboard({ stats, chartData, labels, links = {}, locale, summary, success }) {
    const numberFormat = new Intl.NumberFormat(locale === 'ar' ? 'ar-LY' : 'en-US');
    const date = new Intl.DateTimeFormat(locale === 'ar' ? 'ar-LY' : 'en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    }).format(new Date());

    // Only the stages that have reports, in workflow order.
    const usedStatuses = labels.statuses.filter((s) => Number(stats.by_status[s]) > 0);

    useEffect(() => {
        const charts = [
            buildDoughnut(
                'reportTypesChart',
                [labels.hazard, labels.incident, labels.near_miss, labels.observation],
                [chartData.types.hazard, chartData.types.incident, chartData.types.near_miss, chartData.types.observation],
                [colors.ink, colors.gold, colors.amber, colors.gray],
            ),
            buildRiskBars(
                'riskLevelsChart',
                [labels.low, labels.medium, labels.high, labels.critical],
                [chartData.risks.low, chartData.risks.medium, chartData.risks.high, chartData.risks.critical],
            ),
            buildStatusBars(
                'reportStatusChart',
                usedStatuses,
                usedStatuses.map((s) => labels.status_labels[s]),
                usedStatuses.map((s) => stats.by_status[s]),
                locale === 'ar',
                (status) => links.status && router.get(links.status, { status }),
            ),
        ];

        return () => charts.forEach((chart) => chart?.destroy());
    }, [chartData, labels, stats, links, locale]);

    const cards = [
        { key: 'total', label: labels.total_reports, value: stats.total, note: labels.all_reports_summary, icon: '▤', color: colors.ink },
        { key: 'active', label: labels.active, value: stats.active, note: labels.active_summary, icon: '◷', color: colors.gold },
        { key: 'attention', label: labels.attention, value: stats.attention, note: labels.attention_summary, icon: '⚑', color: '#d14343' },
        { key: 'closed', label: labels.closed, value: stats.closed, note: labels.completed_summary, icon: '✓', color: '#282522' },
    ];

    const chartCards = [
        { id: 'reportTypesChart', title: labels.report_types_chart, values: Object.values(chartData.types) },
        { id: 'riskLevelsChart', title: labels.risk_levels_chart, values: Object.values(chartData.risks) },
        { id: 'reportStatusChart', title: labels.report_status_chart, values: Object.values(stats.by_status) },
    ];

    return (
        <>
            <Head title={`${labels.dashboard} | HSE Reporting System`} />
            <div className="react-dashboard">
                <section className="react-dashboard-intro">
                    <div>
                        <h1>{labels.dashboard}</h1>
                        <p>{summary}</p>
                    </div>
                    <div className="react-dashboard-date">{date}</div>
                </section>

                {success && <div className="react-dashboard-success" role="status">{success}</div>}

                <section className="react-dashboard-stats" aria-label={labels.total_reports}>
                    {cards.map((card) => {
                        const body = (
                            <>
                                <div className="react-stat-label">
                                    <span className="react-stat-icon" aria-hidden="true">{card.icon}</span>
                                    {card.label}
                                </div>
                                <div className="react-stat-value">{numberFormat.format(card.value)}</div>
                                <div className="react-stat-note">{card.note}</div>
                            </>
                        );
                        // Each card opens the report list, already filtered.
                        return links[card.key]
                            ? <Link className="react-stat-card react-stat-link" key={card.key} href={links[card.key]} style={{ '--stat-accent': card.color }}>{body}</Link>
                            : <article className="react-stat-card" key={card.key} style={{ '--stat-accent': card.color }}>{body}</article>;
                    })}
                </section>

                <section className="react-dashboard-charts" aria-label={labels.dashboard}>
                    {chartCards.map((chart) => (
                        <article className="react-chart-card" key={chart.id}>
                            <div className="react-chart-heading">
                                <h2>{chart.title}</h2>
                                <p>{labels.chart_count_and_percent}</p>
                            </div>
                            <div className="react-chart-container">
                                {chart.values.some((value) => Number(value) > 0)
                                    ? <canvas id={chart.id} role="img" aria-label={chart.title} />
                                    : <div className="react-chart-empty">{labels.no_chart_data}</div>}
                            </div>
                        </article>
                    ))}
                </section>
            </div>
        </>
    );
}

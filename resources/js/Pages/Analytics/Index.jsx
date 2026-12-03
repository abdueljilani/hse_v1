import React, { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import Chart from 'chart.js/auto';

const CAUSES = ['direct_cause', 'underlying_cause', 'root_cause'];

/** Ranked horizontal bars (count + share of the largest value). */
function BarList({ items, labelOf, empty, color = '#ffb000' }) {
    if (!items?.length) return <p className="an-empty">{empty}</p>;
    const max = Math.max(...items.map((i) => i.count));
    return (
        <ol className="an-bars">
            {items.map((item) => (
                <li key={item.key}>
                    <div className="an-bar-label"><span>{labelOf(item.key)}</span><strong>{item.count}</strong></div>
                    <div className="an-bar-track"><span style={{ width: `${Math.max(4, (item.count / max) * 100)}%`, background: color }} /></div>
                </li>
            ))}
        </ol>
    );
}

export default function Analytics({ months, monthlyCounts, riskLevels, riskCounts, statusCounts, statuses = [], overdueCount = 0, totalReports, breakdowns = {}, actionStats = {}, hipoCount = 0, filters, labels: l }) {
    const [causeTab, setCauseTab] = useState('root_cause');
    const opt = (group) => (key) => l.opt?.[group]?.[key] || key;

    useEffect(() => {
        const month = new Chart(document.getElementById('analytics-months'), {
            type: 'bar',
            data: { labels: months, datasets: [{ label: l.reports, data: monthlyCounts, backgroundColor: '#ffb000', borderRadius: 5 }] },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
        });
        const risk = new Chart(document.getElementById('analytics-risks'), {
            type: 'doughnut',
            data: { labels: riskLevels.map((k) => l[k]), datasets: [{ data: riskLevels.map((k) => riskCounts[k]), backgroundColor: ['#2e7d32', '#ffb000', '#d9620b', '#c62828'], borderWidth: 2 }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
        });
        return () => { month.destroy(); risk.destroy(); };
    }, [months, monthlyCounts, riskLevels, riskCounts, l]);

    const submit = (e) => {
        e.preventDefault();
        router.get('/analytics', Object.fromEntries(new FormData(e.currentTarget)), { preserveState: true, replace: true });
    };

    const csv = () => {
        const section = (title, group, items) => [[], [title, l.reports], ...(items || []).map((i) => [opt(group)(i.key), i.count])];
        const rows = [
            [l.title], [],
            [l.monthly, l.reports], ...months.map((m, i) => [m, monthlyCounts[i]]),
            [], [l.risk, l.reports], ...riskLevels.map((k) => [l[k], riskCounts[k]]),
            [], [l.an_hipo, hipoCount],
            ...section(l.an_by_department, 'department', breakdowns.department),
            ...section(l.an_by_class, 'event_class', breakdowns.event_class),
            ...CAUSES.flatMap((c) => section(l[c], c, breakdowns[c])),
            [], [l.an_actions], [l.an_open_actions, actionStats.open], [l.an_overdue_actions, actionStats.overdue],
            [l.action_done, actionStats.done], [l.an_completion, actionStats.completion_rate ?? '—'],
        ];
        const text = '﻿' + rows.map((row) => row.map((v) => `"${String(v ?? '').replaceAll('"', '""')}"`).join(',')).join('\r\n');
        const url = URL.createObjectURL(new Blob([text], { type: 'text/csv;charset=utf-8' }));
        const a = document.createElement('a');
        a.href = url; a.download = 'hse-analytics.csv'; a.click();
        URL.revokeObjectURL(url);
    };

    const hipoPct = totalReports ? Math.round((hipoCount / totalReports) * 100) : 0;
    const rate = actionStats.completion_rate;

    return (
        <>
            <Head title={l.title} />
            <div className="react-page">
                <header className="react-page-heading"><div><h1>{l.title}</h1><p>{l.subtitle}</p></div></header>

                <section className="react-stat-grid">
                    {[[l.total, totalReports], [l.wf_active_reports, totalReports - (statusCounts.closed || 0) - (statusCounts.rejected || 0)], [l.pending_approval, statusCounts.pending_approval || 0], [l.wf_overdue_reports, overdueCount], [l.closed, statusCounts.closed || 0]].map(([label, val]) => (
                        <article key={label}><span>{label}</span><strong>{val}</strong></article>
                    ))}
                </section>

                <section className="an-kpis">
                    <article className="an-kpi an-kpi-hipo">
                        <span>{l.an_hipo}</span><strong>{hipoCount}</strong>
                        <small>{(l.an_of_reports || '').replace(':pct', hipoPct)}</small>
                    </article>
                    <article className="an-kpi"><span>{l.an_open_actions}</span><strong>{actionStats.open ?? 0}</strong></article>
                    <article className={`an-kpi${actionStats.overdue ? ' an-kpi-danger' : ''}`}><span>{l.an_overdue_actions}</span><strong>{actionStats.overdue ?? 0}</strong></article>
                    <article className="an-kpi an-kpi-rate">
                        <span>{l.an_completion}</span><strong>{rate === null || rate === undefined ? '—' : `${rate}%`}</strong>
                        <div className="an-ring" style={{ '--p': rate ?? 0 }} aria-hidden="true" />
                    </article>
                </section>

                <section className="react-panel an-no-print">
                    <h2>{l.filter}</h2><p>{l.filter_hint}</p>
                    <form className="react-filter-grid" onSubmit={submit}>
                        <label>{l.start_date}<input type="date" name="start_date" defaultValue={filters.start_date || ''} /></label>
                        <label>{l.end_date}<input type="date" name="end_date" defaultValue={filters.end_date || ''} /></label>
                        <label>{l.risk}<select name="risk_level" defaultValue={filters.risk_level || ''}><option value="">{l.all_risks}</option>{riskLevels.map((k) => <option value={k} key={k}>{l[k]}</option>)}</select></label>
                        <label>{l.status}<select name="status" defaultValue={filters.status || ''}><option value="">{l.all_statuses}</option>{statuses.map((k) => <option value={k} key={k}>{l[k]}</option>)}</select></label>
                        <div className="react-actions"><button className="react-primary">{l.apply}</button><button type="button" className="react-secondary" onClick={() => router.get('/analytics')}>{l.reset}</button></div>
                    </form>
                </section>

                <div className="react-actions an-no-print">
                    <button className="react-secondary" onClick={csv}>{l.export_csv}</button>
                    <button className="react-secondary" onClick={() => window.print()}>{l.export_pdf}</button>
                </div>

                <section className="react-panel"><h2>{l.monthly}</h2><p>{l.monthly_hint}</p><div className="react-analytics-chart"><canvas id="analytics-months" /></div></section>

                <div className="an-two">
                    <section className="react-panel"><h2>{l.risk_analysis}</h2><p>{l.risk_hint}</p><div className="react-analytics-chart"><canvas id="analytics-risks" /></div></section>
                    <section className="react-panel">
                        <h2>{l.an_top_causes}</h2><p>{l.an_top_causes_hint}</p>
                        <div className="an-tabs" role="tablist">
                            {CAUSES.map((c) => <button key={c} type="button" role="tab" aria-selected={causeTab === c} className={causeTab === c ? 'active' : ''} onClick={() => setCauseTab(c)}>{l[c]}</button>)}
                        </div>
                        <BarList items={breakdowns[causeTab]} labelOf={opt(causeTab)} empty={l.an_no_data} color="#171717" />
                    </section>
                </div>

                <div className="an-two">
                    <section className="react-panel"><h2>{l.an_by_department}</h2><p>{l.an_by_department_hint}</p><BarList items={breakdowns.department} labelOf={opt('department')} empty={l.an_no_data} /></section>
                    <section className="react-panel"><h2>{l.an_by_class}</h2><p>{l.an_by_class_hint}</p><BarList items={breakdowns.event_class} labelOf={opt('event_class')} empty={l.an_no_data} color="#d9620b" /></section>
                </div>

                <section className="react-panel">
                    <h2>{l.an_actions}</h2><p>{l.an_actions_hint}</p>
                    {actionStats.total ? (
                        <div className="an-stack" role="img" aria-label={`${l.action_done} ${actionStats.done}, ${l.overdue} ${actionStats.overdue}, ${l.action_open} ${actionStats.open - actionStats.overdue}`}>
                            {[['done', actionStats.done, l.action_done], ['overdue', actionStats.overdue, l.overdue], ['open', actionStats.open - actionStats.overdue, l.action_open]]
                                .filter(([, n]) => n > 0)
                                .map(([k, n, label]) => <span key={k} className={`an-stack-${k}`} style={{ flexGrow: n }}><b>{n}</b> {label}</span>)}
                        </div>
                    ) : <p className="an-empty">{l.an_no_data}</p>}
                </section>
            </div>
        </>
    );
}

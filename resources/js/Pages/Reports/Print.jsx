import React, { useEffect, useRef, useState } from 'react';
import { Head } from '@inertiajs/react';

const listColumns = ['report_number', 'title', 'report_type', 'location', 'risk_level', 'status', 'reported_at'];

export default function PrintReports({ reports = [], singleReport, dataUrl, reportCount = 0, labels: l, generatedAt }) {
    const tableBody = useRef(null);
    const [loadedCount, setLoadedCount] = useState(singleReport ? 1 : 0);
    const [error, setError] = useState('');

    useEffect(() => {
        if (singleReport) {
            const timer = window.setTimeout(() => window.print(), 500);
            return () => window.clearTimeout(timer);
        }

        if (!dataUrl || !tableBody.current) return undefined;

        const abortController = new AbortController();
        let cancelled = false;

        async function loadAndPrint() {
            try {
                const response = await fetch(dataUrl, {
                    headers: { Accept: 'application/x-ndjson', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: abortController.signal,
                });

                if (!response.ok || !response.body) throw new Error('Report stream unavailable');

                const reader = response.body.getReader();
                const decoder = new TextDecoder();
                let pendingText = '';
                let batchCount = 0;
                let totalLoaded = 0;
                let fragment = document.createDocumentFragment();

                const flushRows = () => {
                    if (fragment.childNodes.length) tableBody.current?.appendChild(fragment);
                    fragment = document.createDocumentFragment();
                    batchCount = 0;
                    if (!cancelled) setLoadedCount(totalLoaded);
                };

                const appendLine = (line) => {
                    if (!line.trim()) return;
                    const report = JSON.parse(line);
                    const row = document.createElement('tr');

                    listColumns.forEach((key) => {
                        const cell = document.createElement('td');
                        let value = report[key] ?? '—';

                        if (key === 'reported_at') {
                            value = value ? new Date(value).toLocaleString() : '—';
                        } else if (['report_type', 'risk_level', 'status'].includes(key)) {
                            value = l[report[key]] || report[key];
                        } else if (key === 'location' && report.location) {
                            value = l.opt?.location?.[report.location] || report.location;
                        }

                        cell.textContent = String(value);
                        row.appendChild(cell);
                    });

                    fragment.appendChild(row);
                    batchCount += 1;
                    totalLoaded += 1;
                    if (batchCount >= 100) flushRows();
                };

                while (true) {
                    const { done, value } = await reader.read();
                    pendingText += decoder.decode(value, { stream: !done });
                    const lines = pendingText.split('\n');
                    pendingText = lines.pop() || '';
                    lines.forEach(appendLine);
                    if (batchCount >= 100) flushRows();
                    if (done) break;
                }

                appendLine(pendingText);
                flushRows();

                if (totalLoaded === 0 && tableBody.current) {
                    const row = document.createElement('tr');
                    const cell = document.createElement('td');
                    cell.colSpan = listColumns.length;
                    cell.textContent = l.no_reports || 'No reports';
                    row.appendChild(cell);
                    tableBody.current.appendChild(row);
                }

                if (!cancelled) window.setTimeout(() => window.print(), 300);
            } catch {
                if (!cancelled) setError(l.export_error || 'Unable to prepare reports for printing.');
            }
        }

        loadAndPrint();
        return () => {
            cancelled = true;
            abortController.abort();
        };
    }, [dataUrl, l, singleReport]);

    const items = singleReport ? [singleReport] : reports;
    const value = (report, key) => {
        if (key === 'reported_at') return report.reported_at ? new Date(report.reported_at).toLocaleString() : '—';
        if (['report_type', 'risk_level', 'status'].includes(key)) return l[report[key]] || report[key];
        if (['hipo', 'confirmed_by_investigation'].includes(key)) return report[key] ? l.yes : l.no;
        if (['location', 'department', 'event_class', 'direct_cause', 'underlying_cause', 'root_cause'].includes(key)) return report[key] ? (l.opt?.[key]?.[report[key]] || report[key]) : '—';
        if (key === 'reported_by_id') return report.reported_by?.name || '—';
        if (key === 'notify_user_id') return report.notify_user?.name || '—';
        if (key === 'created_by') return report.user?.name || '—';
        return report[key] || '—';
    };

    const progressMessage = (l.loaded_reports || 'Prepared :loaded of :total reports')
        .replace(':loaded', String(loadedCount))
        .replace(':total', String(reportCount));

    return <>
        <Head title={`${l.reports} | HSE`} />
        <main className="react-print-page">
            <div className="react-print-toolbar">
                <span>{l.reports}</span>
                <button disabled={!singleReport && (loadedCount < reportCount || Boolean(error))} onClick={() => window.print()}>{l.print}</button>
            </div>
            {error && <p className="react-message">{error}</p>}
            {!singleReport && !error && loadedCount < reportCount && (
                <p className="react-print-progress" role="status">{l.loading_reports} {progressMessage}</p>
            )}
            <article className="react-print-sheet">
                <header>
                    <div>
                        <span>HSE REPORTING SYSTEM</span>
                        <h1>{singleReport ? `${l.report_number}: ${singleReport.report_number}` : l.reports}</h1>
                        <p>{l.app_name}</p>
                    </div>
                    <time>{generatedAt}</time>
                </header>
                {singleReport ? (
                    <div className="react-print-details">
                        {['report_number', 'title', 'status', 'location', 'department', 'event_date', 'event_time', 'report_type', 'risk_level', 'event_class', 'hipo', 'description', 'direct_cause', 'direct_cause_comment', 'underlying_cause', 'underlying_cause_comment', 'root_cause', 'root_cause_comment', 'confirmed_by_investigation', 'corrective_action', 'notify_user_id', 'reported_by_id', 'reported_at', 'created_by'].map((key) => (
                            <section key={key}><strong>{key.endsWith('_comment') ? l[key.replace('_comment', '')] + ' - ' + l.comments : ({ report_type: l.type, risk_level: l.severity, corrective_action: l.immediate_actions, notify_user_id: l.notify, reported_by_id: l.reported_by, reported_at: l.date_reported })[key] || l[key]}</strong><div>{value(singleReport, key)}</div></section>
                        ))}
                    </div>
                ) : (
                    <>
                        <p className="react-print-count">{reportCount} · {l.reports}</p>
                        <table>
                            <thead><tr>{listColumns.map((key) => <th key={key}>{l[key]}</th>)}</tr></thead>
                            <tbody ref={tableBody} />
                        </table>
                    </>
                )}
            </article>
        </main>
    </>;
}

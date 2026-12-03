import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import Pagination from '../../Components/Pagination';
import TrashIcon from '../../Components/TrashIcon';

function Select({ name, value, options, all, labels }) {
    return (
        <select name={name} defaultValue={value || ''}>
            <option value="">{all}</option>
            {options.map((k) => <option key={k} value={k}>{labels[k]}</option>)}
        </select>
    );
}

export default function ReportsIndex({ reports, filters, statuses = [], isStaff, labels: l, canDelete, userId, showAuthor, success }) {
    const v = (key) => l[key] || key;
    const submit = (e) => {
        e.preventDefault();
        router.get('/hse-reports', Object.fromEntries(new FormData(e.currentTarget)), { preserveState: true, replace: true });
    };
    const exportQuery = new URLSearchParams(Object.fromEntries(Object.entries(filters || {}).filter(([, value]) => value))).toString();
    const columns = ['report_number', 'title', 'report_type', 'location', 'risk_level', 'status', ...(isStaff ? ['wf_owner'] : []), ...(showAuthor ? ['created_by'] : []), 'reported_at', 'actions'];
    // Employees may delete their own report only while it is new or returned to them.
    const canDeleteRow = (r) => canDelete || (Number(r.user_id) === Number(userId) && ['new', 'returned'].includes(r.status));

    return (
        <>
            <Head title={v('reports')} />
            <div className="react-page">
                <header className="react-page-heading">
                    <h1>{v('reports')}</h1>
                    <Link className="react-primary" href="/hse-reports/create">＋ {v('new_report')}</Link>
                </header>
                {success && <div className="react-message">{success}</div>}

                <form onSubmit={submit} className="react-report-filters">
                    <input type="search" name="search" defaultValue={filters?.search || ''} placeholder={v('search_placeholder')} />
                    <Select name="report_type" value={filters?.report_type} options={['hazard', 'incident', 'near_miss', 'observation']} all={v('all_types')} labels={l} />
                    <Select name="risk_level" value={filters?.risk_level} options={['low', 'medium', 'high', 'critical']} all={v('all_risks')} labels={l} />
                    <Select name="status" value={filters?.status} options={['active', ...statuses]} all={v('all_statuses')} labels={{ ...l, active: l.wf_active_reports }} />
                    {isStaff && (
                        <>
                            <label className="rf-check"><input type="checkbox" name="mine" value="1" defaultChecked={!!filters?.mine} />{v('wf_filter_mine')}</label>
                            <label className="rf-check"><input type="checkbox" name="overdue" value="1" defaultChecked={!!filters?.overdue} />{v('wf_filter_overdue')}</label>
                        </>
                    )}
                    <select name="sort" defaultValue={filters?.sort || 'asc'} aria-label={v('sort_order')} onChange={(e) => e.currentTarget.form.requestSubmit()}>
                        <option value="asc">{v('sort_oldest_first')}</option>
                        <option value="desc">{v('sort_newest_first')}</option>
                    </select>
                    <button className="react-primary react-search-button" aria-label={v('search')} title={v('search')}>
                        <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="10.8" cy="10.8" r="6.8" /><path d="m16 16 5 5" /></svg>
                    </button>
                </form>

                {/* On phones the table turns into cards (see .react-cards-mobile in the CSS); data-label feeds the card labels. */}
                <div className="react-table-wrap react-cards-mobile">
                    <table>
                        <thead><tr>{columns.map((k) => <th key={k}>{v(k)}</th>)}</tr></thead>
                        <tbody>
                            {reports.data.length ? reports.data.map((r) => (
                                <tr key={r.id}>
                                    <td data-label={v('report_number')} className="rc-number">{r.report_number}</td>
                                    <td data-label={v('title')} className="rc-title"><Link href={`/hse-reports/${r.id}`}>{r.title}</Link></td>
                                    <td data-label={v('report_type')}>{v(r.report_type)}</td>
                                    <td data-label={v('location')}>{l.opt?.location?.[r.location] || r.location}</td>
                                    <td data-label={v('risk_level')}><span className={`rc-risk rc-risk-${r.risk_level}`}>{v(r.risk_level)}</span></td>
                                    <td data-label={v('status')}>
                                        <span className={`react-badge ${r.status}`}>{v(r.status)}</span>
                                        {r.is_overdue && <span className="wf-late-chip">{v('wf_overdue')}</span>}
                                    </td>
                                    {isStaff && <td data-label={v('wf_owner')}>{r.owner?.name || '—'}</td>}
                                    {showAuthor && <td data-label={v('created_by')}>{r.user?.name || '—'}</td>}
                                    <td data-label={v('reported_at')}>{r.reported_at ? new Date(r.reported_at).toLocaleString() : '—'}</td>
                                    <td className="rc-actions">
                                        <div className="react-row-actions">
                                            <Link className="react-small-link" href={`/hse-reports/${r.id}`}>{v('view_details')}</Link>
                                            {canDeleteRow(r) && (
                                                <button className="react-small-danger react-icon-btn" title={v('delete_report')} aria-label={v('delete_report')}
                                                    onClick={() => confirm(v('confirm_delete_report')) && router.delete(`/hse-reports/${r.id}`)}><TrashIcon /></button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            )) : <tr><td colSpan={columns.length} className="react-empty">{v('no_reports')}</td></tr>}
                        </tbody>
                    </table>
                </div>

                <Pagination paginator={reports} preserveScroll />

                <section className="react-export">
                    <div><strong>{v('reports')}</strong><small>{v('export_all_hint')}</small></div>
                    <div className="react-actions">
                        <a href={`/hse-reports/export/excel${exportQuery ? `?${exportQuery}` : ''}`}>{v('export_excel')}</a>
                        <a href={`/hse-reports/export/pdf${exportQuery ? `?${exportQuery}` : ''}`} target="_blank" rel="noreferrer">{v('export_pdf')}</a>
                    </div>
                </section>
            </div>
        </>
    );
}

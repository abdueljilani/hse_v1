import React, { useEffect, useRef, useState } from 'react';

const OTHER = 'other';

/**
 * A dropdown whose "Other" option opens a text box for a value that is not in the list.
 * The typed text is stored in the field itself; while it is empty the field holds "other".
 */
function OtherSelect({ value, list, labelOf, placeholder, otherPlaceholder, backLabel, onChange }) {
    const current = value ?? '';
    const hasOther = list.includes(OTHER);
    const [otherMode, setOtherMode] = useState(hasOther && (current === OTHER || (current !== '' && !list.includes(current))));
    const [focusText, setFocusText] = useState(false);
    const textRef = useRef(null);

    // Follow outside changes to the value (e.g. "Discard draft" clears the form).
    useEffect(() => {
        if (current === '' || (list.includes(current) && current !== OTHER)) setOtherMode(false);
        else if (hasOther) setOtherMode(true);
    }, [current]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        if (focusText && textRef.current) {
            textRef.current.focus();
            setFocusText(false);
        }
    }, [focusText]);

    const pick = (v) => {
        if (v === OTHER && hasOther) {
            setOtherMode(true);
            setFocusText(true);
            onChange(OTHER);
            return;
        }
        setOtherMode(false);
        onChange(v);
    };

    // A custom value no longer in the list (e.g. the "other" option was removed) still shows as an option.
    const orphan = !hasOther && current !== '' && !list.includes(current);

    // "Other" turns the same box into a text field; the × button brings the list back.
    if (otherMode) {
        return (
            <div className="sn-other">
                <input
                    ref={textRef}
                    className="sn-input"
                    type="text"
                    maxLength={255}
                    value={current === OTHER ? '' : current}
                    placeholder={otherPlaceholder}
                    onChange={(e) => onChange(e.target.value.trim() === '' ? OTHER : e.target.value)}
                />
                <button type="button" className="sn-other-back" aria-label={backLabel} title={backLabel} onClick={() => pick('')}>×</button>
            </div>
        );
    }

    return (
        <select className="sn-input" value={current} onChange={(e) => pick(e.target.value)}>
            <option value="">{placeholder}</option>
            {orphan && <option value={current}>{labelOf(current)}</option>}
            {list.map((o) => <option key={o} value={o}>{labelOf(o)}</option>)}
        </select>
    );
}

const TYPES = ['hazard', 'incident', 'near_miss', 'observation'];
const SEVERITIES = ['low', 'medium', 'high', 'critical'];
const CAUSES = ['direct_cause', 'underlying_cause', 'root_cause'];

const ICONS = {
    event: <><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21Z" /><circle cx="12" cy="9.5" r="2.5" /></>,
    classification: <><path d="M12 3 2.5 20h19L12 3Z" /><path d="M12 10v4" /><path d="M12 17.5h.01" /></>,
    description: <><path d="M5 4h10l4 4v12H5z" /><path d="M14 4v5h5" /><path d="M8.5 13h7" /><path d="M8.5 16.5h5" /></>,
    causes: <><circle cx="11" cy="11" r="6.5" /><path d="m20 20-4.2-4.2" /><path d="M11 8v3l2 1.5" /></>,
    actions: <><path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8" /><path d="M10.3 20a1.9 1.9 0 0 0 3.4 0" /></>,
    hazard: <><path d="M12 3 2.5 20h19L12 3Z" /><path d="M12 10v4" /><path d="M12 17.5h.01" /></>,
    incident: <><circle cx="12" cy="12" r="9" /><path d="m15 9-6 6" /><path d="m9 9 6 6" /></>,
    near_miss: <><circle cx="12" cy="12" r="9" /><circle cx="12" cy="12" r="4.5" /><path d="M12 12h.01" /></>,
    observation: <><path d="M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Z" /><circle cx="12" cy="12" r="3" /></>,
};

const Icon = ({ name, size = 18 }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{ICONS[name]}</svg>
);

function Section({ icon, title, hint, step, children, aside }) {
    return (
        <section className="sn-section">
            <header className="sn-section-head">
                <span className="sn-section-icon"><Icon name={icon} /></span>
                <div>
                    <h2>{step && <span className="sn-step">{step}</span>}{title}</h2>
                    {hint && <p>{hint}</p>}
                </div>
                {aside && <div className="sn-section-aside">{aside}</div>}
            </header>
            <div className="sn-section-body">{children}</div>
        </section>
    );
}

function Field({ label, k, req, readOnly, errors, wide, children }) {
    return (
        <div className={`sn-field${wide ? ' sn-wide' : ''}${errors[k] ? ' sn-has-error' : ''}`}>
            <label>{label}{req && !readOnly && <span className="sn-star">*</span>}</label>
            {children}
            {errors[k] && <small className="sn-error">{errors[k]}</small>}
        </div>
    );
}

function Toggle({ checked, onChange, readOnly, yes, no }) {
    if (readOnly) return <span className={`sn-chip ${checked ? 'sn-chip-on' : ''}`}>{checked ? yes : no}</span>;
    return (
        <button type="button" role="switch" aria-checked={!!checked} className={`sn-switch${checked ? ' on' : ''}`} onClick={() => onChange(!checked)}>
            <span className="sn-switch-knob" />
            <span className="sn-switch-text">{checked ? yes : no}</span>
        </button>
    );
}

/**
 * Safe.Net report form. Editable (create / edit) or readOnly (show).
 *  - employeeMode: only the event section (employees report, the HSE team completes the analysis)
 *  - names: readOnly display names { reported_by_id, notify_user_id }
 */
export default function SafeNetSheet({ data, setData, errors = {}, labels: l, options = {}, users = [], refNo, status, statusOptions, readOnly = false, employeeMode = false, names = {} }) {
    const opt = (group, key) => (key ? (l.opt?.[group]?.[key] || key) : '');
    const show = (v) => (v === null || v === undefined || v === '' ? '—' : v);
    const set = (key) => (e) => setData(key, e.target.value);
    const fp = { readOnly, errors };

    const input = (key, type = 'text', extra = {}) =>
        readOnly
            ? <div className="sn-value">{show(key === 'event_time' && data[key] ? String(data[key]).slice(0, 5) : data[key])}</div>
            : <input className="sn-input" type={type} value={data[key] ?? ''} onChange={set(key)} {...extra} />;

    const select = (key, list, labelOf, placeholder = l.select_option) =>
        readOnly
            ? <div className="sn-value">{show(labelOf(data[key]))}</div>
            : (
                <OtherSelect
                    value={data[key]}
                    list={list}
                    labelOf={labelOf}
                    placeholder={placeholder}
                    otherPlaceholder={l.other_placeholder}
                    backLabel={l.back_to_list}
                    onChange={(v) => setData(key, v)}
                />
            );

    const area = (key, rows = 4, extra = {}) =>
        readOnly
            ? <div className="sn-value sn-value-area">{show(data[key])}</div>
            : <textarea className="sn-input sn-area" rows={rows} value={data[key] ?? ''} onChange={set(key)} {...extra} />;

    const userSelect = (key) =>
        readOnly
            ? <div className="sn-value">{show(names[key])}</div>
            : (
                <select className="sn-input" value={data[key] ?? ''} onChange={(e) => setData(key, e.target.value ? Number(e.target.value) : '')}>
                    <option value="">{l.select_employee}</option>
                    {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                </select>
            );

    const pills = (key, list, variant) => (
        <div className={`sn-pills sn-pills-${variant}`} role="radiogroup">
            {list.map((o) => {
                const active = data[key] === o;
                if (readOnly && !active) return null;
                return (
                    <button
                        key={o}
                        type="button"
                        role="radio"
                        aria-checked={active}
                        disabled={readOnly}
                        className={`sn-pill sn-pill-${o}${active ? ' active' : ''}`}
                        onClick={() => setData(key, o)}
                    >
                        {variant === 'type' ? <Icon name={o} size={17} /> : <span className="sn-dot" />}
                        {l[o]}
                    </button>
                );
            })}
            {readOnly && !data[key] && <div className="sn-value">—</div>}
        </div>
    );

    const descLength = (data.description || '').length;
    let step = 0;
    const next = () => (readOnly ? null : ++step);

    return (
        <div className={`sn-sheet${readOnly ? ' sn-readonly' : ''}`}>
            <header className="sn-hero">
                <div className="sn-hero-brand">
                    <span className="sn-hero-logo"><img src="/images/logo-symbol.svg" alt="" /></span>
                    <div>
                        <small>{l.company_name}</small>
                        <h1>{l.safenet_report}</h1>
                    </div>
                </div>
                <div className="sn-hero-meta">
                    <div className="sn-meta-item">
                        <small>{l.ref_no}</small>
                        <strong className={refNo ? '' : 'sn-muted'}>{refNo || l.tba}</strong>
                    </div>
                    <div className="sn-meta-item">
                        <small>{l.status}</small>
                        {statusOptions && !readOnly ? (
                            <select className="sn-status-select" value={data.status} onChange={set('status')}>
                                {statusOptions.map((s) => <option key={s} value={s}>{l[s]}</option>)}
                            </select>
                        ) : <span className={`react-badge ${status}`}>{l[status] || status}</span>}
                    </div>
                </div>
            </header>
            {(errors.status || errors.report_number) && <small className="sn-error sn-block-error">{errors.status || errors.report_number}</small>}

            {employeeMode && !readOnly && <div className="sn-note">{l.employee_form_hint}</div>}

            <div className="sn-title-field">
                <label>{l.title}{!readOnly && <span className="sn-star">*</span>}</label>
                {readOnly
                    ? <div className="sn-title-value">{data.title}</div>
                    : <input className="sn-title-input" required value={data.title ?? ''} onChange={set('title')} placeholder={l.title_placeholder} maxLength={255} />}
                {errors.title && <small className="sn-error">{errors.title}</small>}
            </div>

            <Section icon="event" step={next()} title={l.section_event} hint={l.section_event_hint}>
                <div className="sn-grid">
                    <Field {...fp} label={l.location} k="location" req>{select('location', options.location || [], (k) => opt('location', k))}</Field>
                    <Field {...fp} label={l.department} k="department">{select('department', options.department || [], (k) => opt('department', k))}</Field>
                    <Field {...fp} label={l.event_date} k="event_date" req>{input('event_date', 'date', { required: true, max: toLocalInput().slice(0, 10) })}</Field>
                    <Field {...fp} label={l.event_time} k="event_time">{input('event_time', 'time')}</Field>
                </div>
            </Section>

            <Section icon="classification" step={next()} title={l.section_classification} hint={l.section_classification_hint}>
                <Field {...fp} label={l.type} k="report_type" req wide>{pills('report_type', TYPES, 'type')}</Field>
                <Field {...fp} label={l.severity} k="risk_level" req wide>{pills('risk_level', SEVERITIES, 'severity')}</Field>
                <div className="sn-grid">
                    <Field {...fp} label={l.event_class} k="event_class">{select('event_class', options.event_class || [], (k) => opt('event_class', k))}</Field>
                    <Field {...fp} label={l.hipo} k="hipo">
                        <div className="sn-inline">
                            <Toggle checked={!!data.hipo} readOnly={readOnly} onChange={(v) => setData('hipo', v)} yes={l.yes} no={l.no} />
                            {!readOnly && <small className="sn-help">{l.hipo_hint}</small>}
                        </div>
                    </Field>
                </div>
            </Section>

            <Section icon="description" step={next()} title={l.section_description} hint={!readOnly && l.description_hint}>
                <Field {...fp} label={l.description} k="description" req wide>
                    {area('description', 6, { required: true })}
                    {!readOnly && <small className="sn-counter">{descLength} {l.characters}</small>}
                </Field>
            </Section>

            {!employeeMode && (
                <>
                    <Section
                        icon="causes"
                        step={next()}
                        title={l.section_causes}
                        hint={l.section_causes_hint}
                        aside={
                            <label className="sn-confirm">
                                <span>{l.confirmed_by_investigation}</span>
                                <Toggle checked={!!data.confirmed_by_investigation} readOnly={readOnly} onChange={(v) => setData('confirmed_by_investigation', v)} yes={l.yes} no={l.no} />
                            </label>
                        }
                    >
                        <div className="sn-causes">
                            {CAUSES.map((c, i) => (
                                <div className="sn-cause" key={c}>
                                    <span className="sn-cause-index">{i + 1}</span>
                                    <Field {...fp} label={l[c]} k={c}>{select(c, options[c] || [], (k) => opt(c, k))}</Field>
                                    <Field {...fp} label={l.comments} k={`${c}_comment`}>{area(`${c}_comment`, 2)}</Field>
                                </div>
                            ))}
                        </div>
                    </Section>

                    <Section icon="actions" step={next()} title={l.section_actions} hint={l.section_actions_hint}>
                        <Field {...fp} label={l.immediate_actions} k="corrective_action" wide>{area('corrective_action', 4)}</Field>
                        <div className="sn-grid sn-grid-3">
                            <Field {...fp} label={l.notify} k="notify_user_id">{userSelect('notify_user_id')}</Field>
                            <Field {...fp} label={l.reported_by} k="reported_by_id">{userSelect('reported_by_id')}</Field>
                            <Field {...fp} label={l.date_reported} k="reported_at">
                                {readOnly
                                    ? <div className="sn-value">{data.reported_at ? new Date(data.reported_at).toLocaleString() : '—'}</div>
                                    : <input className="sn-input" type="datetime-local" value={data.reported_at ?? ''} onChange={set('reported_at')} />}
                            </Field>
                        </div>
                    </Section>
                </>
            )}
        </div>
    );
}

/** Convert an ISO datetime string to the value format of <input type="datetime-local">. */
export function toLocalInput(value) {
    const date = value ? new Date(value) : new Date();
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

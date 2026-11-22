import React, { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import TrashIcon from '../../../Components/TrashIcon';

const opts = { preserveScroll: true, preserveState: true };

function OptionRow({ option, index, count, labels: l }) {
    const [draft, setDraft] = useState({ label_ar: option.label_ar, label_en: option.label_en });
    useEffect(() => setDraft({ label_ar: option.label_ar, label_en: option.label_en }), [option.label_ar, option.label_en]);
    const dirty = draft.label_ar !== option.label_ar || draft.label_en !== option.label_en;
    const url = `/admin/options/${option.id}`;

    return (
        <li className={`opt-row${option.is_active ? '' : ' is-inactive'}`}>
            <div className="opt-order">
                <button type="button" disabled={index === 0} title={l.move_up} aria-label={l.move_up} onClick={() => router.post(`${url}/move`, { direction: 'up' }, opts)}>▲</button>
                <button type="button" disabled={index === count - 1} title={l.move_down} aria-label={l.move_down} onClick={() => router.post(`${url}/move`, { direction: 'down' }, opts)}>▼</button>
            </div>
            <form className="opt-fields" onSubmit={(e) => { e.preventDefault(); router.patch(url, draft, opts); }}>
                <input className="sn-input" dir="rtl" aria-label={l.label_ar} value={draft.label_ar} onChange={(e) => setDraft({ ...draft, label_ar: e.target.value })} required maxLength={255} />
                <input className="sn-input" dir="ltr" aria-label={l.label_en} value={draft.label_en} onChange={(e) => setDraft({ ...draft, label_en: e.target.value })} required maxLength={255} />
                {dirty && <button className="react-primary opt-save">{l.save}</button>}
            </form>
            <span className={`opt-usage${option.usage ? ' used' : ''}`}>{option.usage ? (l.used_in_reports || '').replace(':count', option.usage) : l.not_used}</span>
            <button type="button" role="switch" aria-checked={option.is_active} title={option.is_active ? l.hide_option : l.show_option}
                className={`sn-switch opt-switch${option.is_active ? ' on' : ''}`} onClick={() => router.patch(url, { is_active: !option.is_active }, opts)}>
                <span className="sn-switch-knob" /><span className="sn-switch-text">{option.is_active ? l.active : l.inactive}</span>
            </button>
            {option.usage === 0 ? (
                <button type="button" className="react-small-danger react-icon-btn opt-delete" title={l.remove} aria-label={l.remove}
                    onClick={() => confirm(l.confirm_delete_option) && router.delete(url, opts)}><TrashIcon size={14} /></button>
            ) : <span className="opt-delete-placeholder" />}
        </li>
    );
}

export default function OptionsIndex({ groups, options, labels: l, success }) {
    const { errors = {} } = usePage().props;
    const [group, setGroup] = useState(groups[0]);
    const [draft, setDraft] = useState({ label_ar: '', label_en: '' });
    const items = options[group] || [];

    const add = (e) => {
        e.preventDefault();
        router.post('/admin/options', { group, ...draft }, { ...opts, onSuccess: () => setDraft({ label_ar: '', label_en: '' }) });
    };

    return (
        <>
            <Head title={l.manage_lists} />
            <div className="react-page opt-page">
                <header className="react-page-heading"><div><h1>{l.manage_lists}</h1><p>{l.manage_lists_hint}</p></div></header>
                {success && <div className="react-message">{success}</div>}
                {errors.option && <div className="react-auth-error">{errors.option}</div>}

                <div className="act-tabs" role="tablist">
                    {groups.map((g) => (
                        <button key={g} type="button" role="tab" aria-selected={g === group} className={`act-tab${g === group ? ' active' : ''}`} onClick={() => setGroup(g)}>
                            {l[g]}<span>{(options[g] || []).length}</span>
                        </button>
                    ))}
                </div>

                <section className="sn-section">
                    <div className="opt-head">
                        <span />
                        <span className="opt-head-fields"><span>{l.label_ar}</span><span>{l.label_en}</span></span>
                        <span />
                    </div>
                    <ul className="opt-list">
                        {items.map((o, i) => <OptionRow key={o.id} option={o} index={i} count={items.length} labels={l} />)}
                    </ul>
                    <form className="opt-add" onSubmit={add}>
                        <input className="sn-input" dir="rtl" placeholder={l.label_ar} value={draft.label_ar} onChange={(e) => setDraft({ ...draft, label_ar: e.target.value })} required maxLength={255} />
                        <input className="sn-input" dir="ltr" placeholder={l.label_en} value={draft.label_en} onChange={(e) => setDraft({ ...draft, label_en: e.target.value })} required maxLength={255} />
                        <button className="react-primary">＋ {l.add_option}</button>
                    </form>
                    {(errors.label_ar || errors.label_en) && <small className="sn-error opt-error">{errors.label_ar || errors.label_en}</small>}
                </section>
                <p className="opt-note">{l.inactive_hint}</p>
            </div>
        </>
    );
}

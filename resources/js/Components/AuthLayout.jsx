import React, { useState } from 'react';
import { Head } from '@inertiajs/react';

const Icon = ({ d, size = 18 }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{d}</svg>
);

export const ICONS = {
    mail: <><rect x="3" y="5" width="18" height="14" rx="2.5" /><path d="m4 7 8 6 8-6" /></>,
    lock: <><rect x="4.5" y="10.5" width="15" height="10" rx="2.5" /><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3" /></>,
    user: <><circle cx="12" cy="8" r="4" /><path d="M4.5 20a7.5 7.5 0 0 1 15 0" /></>,
    eye: <><path d="M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Z" /><circle cx="12" cy="12" r="3" /></>,
    eyeOff: <><path d="M3 3l18 18" /><path d="M10.6 5.1A9.9 9.9 0 0 1 12 5c6 0 9.5 7 9.5 7a17 17 0 0 1-3.1 4M6.6 6.6C4 8.4 2.5 12 2.5 12s3.5 7 9.5 7a9.6 9.6 0 0 0 4.4-1" /><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" /></>,
    alert: <><path d="M12 3 2.5 20h19L12 3Z" /><path d="M12 10v4" /><path d="M12 17.5h.01" /></>,
    actions: <><path d="m4 6.5 1.5 1.5L8 5.5" /><path d="m4 12.5 1.5 1.5L8 11.5" /><path d="m4 18.5 1.5 1.5L8 17.5" /><path d="M11 7h9" /><path d="M11 13h9" /><path d="M11 19h9" /></>,
    chart: <><path d="M4 20V10" /><path d="M10 20V4" /><path d="M16 20v-7" /><path d="M22 20H2" /></>,
    globe: <><circle cx="12" cy="12" r="9" /><path d="M3 12h18" /><path d="M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18" /></>,
};

/** Text input with a leading icon; password fields get a show/hide toggle and a Caps Lock warning. */
export function AuthInput({ id, label, icon, type = 'text', value, onChange, error, hint, labels: l, autoComplete, placeholder, autoFocus }) {
    const [visible, setVisible] = useState(false);
    const [caps, setCaps] = useState(false);
    const isPassword = type === 'password';
    const checkCaps = (e) => setCaps(Boolean(e.getModifierState?.('CapsLock')));

    return (
        <div className={`lg-field${error ? ' has-error' : ''}`}>
            <label htmlFor={id}>{label}</label>
            <div className="lg-input">
                <span className="lg-input-icon"><Icon d={ICONS[icon]} /></span>
                <input
                    id={id}
                    type={isPassword && visible ? 'text' : type}
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    onKeyUp={isPassword ? checkCaps : undefined}
                    onKeyDown={isPassword ? checkCaps : undefined}
                    onBlur={() => setCaps(false)}
                    autoComplete={autoComplete}
                    placeholder={placeholder}
                    autoFocus={autoFocus}
                    dir={type === 'email' ? 'ltr' : undefined}
                    aria-invalid={Boolean(error)}
                    required
                />
                {isPassword && (
                    <button type="button" className="lg-eye" onClick={() => setVisible(!visible)}
                        aria-label={visible ? l.auth_hide_password : l.auth_show_password} title={visible ? l.auth_hide_password : l.auth_show_password}>
                        <Icon d={visible ? ICONS.eyeOff : ICONS.eye} />
                    </button>
                )}
            </div>
            {isPassword && caps && <small className="lg-caps"><Icon d={ICONS.alert} size={13} /> {l.auth_caps_lock}</small>}
            {hint && !error && <small className="lg-hint">{hint}</small>}
            {error && <small className="lg-error">{error}</small>}
        </div>
    );
}

/** Split-screen frame for the guest pages: dark brand panel + form panel. */
export default function AuthLayout({ title, labels: l, children }) {
    const isAr = l.locale !== 'en';

    return (
        <>
            <Head title={title} />
            <main className="lg-page" dir={isAr ? 'rtl' : 'ltr'}>
                <div className="lg-card">
                    <aside className="lg-brand">
                        <span className="lg-stripes" aria-hidden="true" />
                        <div className="lg-brand-top">
                            <span className="lg-logo"><img src="/images/logo.png?v=2" alt="" /></span>
                            <div>
                                <strong>{l.app_name}</strong>
                                <small>{l.company_name}</small>
                            </div>
                        </div>
                        <div className="lg-brand-main">
                            <span className="lg-tagline">{l.auth_tagline}</span>
                            <h1>{l.auth_system_name}</h1>
                            <ul className="lg-features">
                                {[['alert', l.auth_feature_report], ['actions', l.auth_feature_actions], ['chart', l.auth_feature_analytics]].map(([icon, text]) => (
                                    <li key={icon}><span><Icon d={ICONS[icon]} /></span>{text}</li>
                                ))}
                            </ul>
                        </div>
                        <small className="lg-rights">{(l.auth_rights || '').replace(':year', l.year)}</small>
                    </aside>

                    <section className="lg-panel">
                        <a className="lg-lang" href={`/language/${isAr ? 'en' : 'ar'}`}>
                            <Icon d={ICONS.globe} size={15} />{l.auth_lang_switch}
                        </a>
                        <div className="lg-form-wrap">{children}</div>
                    </section>
                </div>
            </main>
        </>
    );
}

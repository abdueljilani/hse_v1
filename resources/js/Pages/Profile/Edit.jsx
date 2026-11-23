import React from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AuthInput } from '../../Components/AuthLayout';

const LockIcon = () => (
    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <rect x="4.5" y="10.5" width="15" height="10" rx="2.5" /><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3" />
    </svg>
);

const initials = (name = '') => name.trim().split(/\s+/).slice(0, 2).map((w) => w[0] || '').join('').toUpperCase() || '؟';

function IdentityField({ label, value, locked, lockHint, children }) {
    return (
        <div className="pf-field">
            <label>{label}</label>
            {locked ? (
                <div className="pf-locked" title={lockHint}>
                    <span dir="auto">{value}</span>
                    <LockIcon />
                </div>
            ) : children}
        </div>
    );
}

export default function ProfileEdit({ user, canEditIdentity, stats, status, labels: l }) {
    const { app } = usePage().props;
    const locale = app?.locale === 'en' ? 'en' : 'ar';
    const profile = useForm({ name: user.name ?? '', email: user.email ?? '' });
    const password = useForm({ current_password: '', password: '', password_confirmation: '' });

    const savePassword = (e) => {
        e.preventDefault();
        password.put('/password', { errorBag: 'updatePassword', preserveScroll: true, onSuccess: () => password.reset() });
    };

    const statCards = [
        { key: 'reports', label: l.pf_my_reports, value: stats.reports, href: '/hse-reports' },
        { key: 'actions', label: l.pf_open_actions, value: stats.open_actions, href: '/actions', note: stats.overdue_actions ? (l.pf_overdue || '').replace(':count', stats.overdue_actions) : null },
        { key: 'notifications', label: l.pf_unread, value: stats.unread_notifications, href: '/notifications' },
    ];

    return (
        <>
            <Head title={l.pf_title} />
            <div className="react-page pf-page">
                {status && (
                    <div className="react-message" role="status">
                        {status === 'password-updated' ? l.pf_password_updated : l.pf_profile_updated}
                    </div>
                )}

                {/* Identity card */}
                <section className="pf-hero">
                    <span className="pf-avatar" aria-hidden="true">{initials(user.name)}</span>
                    <div className="pf-hero-text">
                        <h1 dir="auto">{user.name}</h1>
                        <span className="pf-email" dir="ltr">{user.email}</span>
                        <div className="pf-tags">
                            <span className={`pf-role pf-role-${user.role}`}>{l[user.role] || user.role}</span>
                            {user.created_at && (
                                <span className="pf-since">{(l.pf_member_since || '').replace(':date', new Date(user.created_at).toLocaleDateString(locale === 'ar' ? 'ar-LY' : 'en-GB', { year: 'numeric', month: 'long', day: 'numeric' }))}</span>
                            )}
                        </div>
                    </div>
                </section>

                {/* Activity */}
                <section className="pf-stats">
                    {statCards.map((s) => (
                        <Link key={s.key} href={s.href} className={`pf-stat pf-stat-${s.key}`}>
                            <span className="pf-stat-label">{s.label}</span>
                            <strong>{s.value}</strong>
                            {s.note ? <small className="pf-stat-note">{s.note}</small> : <small className="pf-stat-link">{l.pf_view} {locale === 'ar' ? '←' : '→'}</small>}
                        </Link>
                    ))}
                </section>

                <div className="pf-grid">
                    {/* Account details */}
                    <section className="sn-section pf-card">
                        <header className="pf-card-head">
                            <h2>{l.pf_account}</h2>
                            {!canEditIdentity && <p>{l.pf_locked_hint}</p>}
                        </header>
                        <form className="pf-form" onSubmit={(e) => { e.preventDefault(); profile.patch('/profile', { preserveScroll: true }); }}>
                            <IdentityField label={l.name} value={user.name} locked={!canEditIdentity} lockHint={l.pf_locked_hint}>
                                <input className="sn-input" value={profile.data.name} onChange={(e) => profile.setData('name', e.target.value)} required maxLength={255} />
                                {profile.errors.name && <small className="sn-error">{profile.errors.name}</small>}
                            </IdentityField>
                            <IdentityField label={l.email} value={user.email} locked={!canEditIdentity} lockHint={l.pf_locked_hint}>
                                <input className="sn-input" type="email" dir="ltr" value={profile.data.email} onChange={(e) => profile.setData('email', e.target.value)} required maxLength={255} />
                                {profile.errors.email && <small className="sn-error">{profile.errors.email}</small>}
                            </IdentityField>
                            <IdentityField label={l.role} value={l[user.role] || user.role} locked lockHint={l.pf_locked_hint} />
                            {canEditIdentity && (
                                <button className="react-primary pf-submit" disabled={profile.processing || !profile.isDirty}>{l.pf_save}</button>
                            )}
                        </form>
                    </section>

                    {/* Password */}
                    <section className="sn-section pf-card">
                        <header className="pf-card-head">
                            <h2>{l.pf_password}</h2>
                            <p>{l.pf_password_hint}</p>
                        </header>
                        <form className="pf-form" onSubmit={savePassword}>
                            <AuthInput id="current_password" label={l.pf_current_password} icon="lock" type="password" labels={l}
                                value={password.data.current_password} onChange={(v) => password.setData('current_password', v)}
                                error={password.errors.current_password} autoComplete="current-password" />
                            <AuthInput id="new_password" label={l.pf_new_password} icon="lock" type="password" labels={l}
                                value={password.data.password} onChange={(v) => password.setData('password', v)}
                                error={password.errors.password} autoComplete="new-password" hint={l.auth_password_rule} />
                            <AuthInput id="password_confirmation" label={l.pf_confirm_password} icon="lock" type="password" labels={l}
                                value={password.data.password_confirmation} onChange={(v) => password.setData('password_confirmation', v)}
                                error={password.errors.password_confirmation} autoComplete="new-password" />
                            <button className="react-primary pf-submit" disabled={password.processing}>{l.pf_save_password}</button>
                        </form>
                    </section>
                </div>
            </div>
        </>
    );
}

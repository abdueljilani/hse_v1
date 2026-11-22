import React from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AuthLayout, { AuthInput } from '../../Components/AuthLayout';

export default function Login({ labels: l, status }) {
    const form = useForm({ email: '', password: '', remember: false });
    const errors = usePage().props.errors || {};
    // Errors not tied to a visible field (e.g. "pending approval") are shown in the banner.
    const generalError = Object.entries(errors).find(([k]) => !['email', 'password'].includes(k))?.[1];

    const submit = (e) => {
        e.preventDefault();
        form.post('/login', { onSuccess: () => window.location.reload(), onFinish: () => form.reset('password') });
    };

    return (
        <AuthLayout title={l.auth_login_title} labels={l}>
            <header className="lg-head">
                <h2>{l.auth_login_title}</h2>
                <p>{l.auth_login_subtitle}</p>
            </header>

            {status && <div className="lg-banner lg-banner-ok" role="status">{status}</div>}
            {generalError && <div className="lg-banner lg-banner-error" role="alert">{generalError}</div>}

            <form className="lg-form" onSubmit={submit} noValidate={false}>
                <AuthInput id="email" label={l.email} icon="mail" type="email" labels={l} autoFocus
                    value={form.data.email} onChange={(v) => form.setData('email', v)} error={form.errors.email}
                    autoComplete="username" placeholder={l.auth_email_placeholder} />
                <AuthInput id="password" label={l.password} icon="lock" type="password" labels={l}
                    value={form.data.password} onChange={(v) => form.setData('password', v)} error={form.errors.password}
                    autoComplete="current-password" placeholder={l.auth_password_placeholder} />

                <div className="lg-row">
                    <button type="button" role="switch" aria-checked={form.data.remember}
                        className={`lg-switch${form.data.remember ? ' on' : ''}`} onClick={() => form.setData('remember', !form.data.remember)}>
                        <span className="lg-switch-track"><span className="lg-switch-knob" /></span>
                        {l.auth_remember}
                    </button>
                </div>

                <button className="lg-submit" disabled={form.processing}>
                    {form.processing && <span className="lg-spinner" aria-hidden="true" />}
                    {l.auth_login_button}
                </button>
            </form>

            <p className="lg-note">{l.auth_forgot_note}</p>
            <p className="lg-switch-page">{l.auth_no_account} <Link href="/register">{l.auth_request_join}</Link></p>
        </AuthLayout>
    );
}

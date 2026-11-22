import React from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AuthLayout, { AuthInput } from '../../Components/AuthLayout';

export default function Register({ labels: l }) {
    const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });
    const errors = usePage().props.errors || {};
    const fields = ['name', 'email', 'password', 'password_confirmation'];
    const generalError = Object.entries(errors).find(([k]) => !fields.includes(k))?.[1];

    return (
        <AuthLayout title={l.auth_register_title} labels={l}>
            <header className="lg-head">
                <h2>{l.auth_register_title}</h2>
                <p>{l.auth_register_subtitle}</p>
            </header>

            {generalError && <div className="lg-banner lg-banner-error" role="alert">{generalError}</div>}

            <form className="lg-form" onSubmit={(e) => { e.preventDefault(); form.post('/register', { onFinish: () => form.reset('password', 'password_confirmation') }); }}>
                <AuthInput id="name" label={l.name} icon="user" labels={l} autoFocus
                    value={form.data.name} onChange={(v) => form.setData('name', v)} error={form.errors.name}
                    autoComplete="name" placeholder={l.auth_name_placeholder} />
                <AuthInput id="email" label={l.email} icon="mail" type="email" labels={l}
                    value={form.data.email} onChange={(v) => form.setData('email', v)} error={form.errors.email}
                    autoComplete="email" placeholder={l.auth_email_placeholder} />
                <AuthInput id="password" label={l.password} icon="lock" type="password" labels={l}
                    value={form.data.password} onChange={(v) => form.setData('password', v)} error={form.errors.password}
                    autoComplete="new-password" placeholder={l.auth_password_placeholder} hint={l.auth_password_rule} />
                <AuthInput id="password_confirmation" label={l.confirm_password} icon="lock" type="password" labels={l}
                    value={form.data.password_confirmation} onChange={(v) => form.setData('password_confirmation', v)} error={form.errors.password_confirmation}
                    autoComplete="new-password" placeholder={l.auth_confirm_placeholder} />

                <button className="lg-submit" disabled={form.processing}>
                    {form.processing && <span className="lg-spinner" aria-hidden="true" />}
                    {l.auth_register_button}
                </button>
            </form>

            <p className="lg-switch-page">{l.auth_have_account} <Link href="/login">{l.auth_sign_in}</Link></p>
        </AuthLayout>
    );
}

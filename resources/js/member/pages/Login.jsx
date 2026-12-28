import { Head, Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import AuthenticatorCode from '../AuthenticatorCode';
import { Brand } from '../Shell';

export default function Login() {
    const form = useForm({ email: '', password: '', code: '' });
    const [verifying, setVerifying] = useState(false);
    const [recovery, setRecovery] = useState(false);
    const codeInput = useRef(null);

    function changeField(field, value) {
        form.setData(field, value);
        form.clearErrors(field);
    }

    function backToLogin() {
        setVerifying(false);
        setRecovery(false);
        form.reset('password', 'code');
        form.clearErrors();
    }

    function switchMethod() {
        setRecovery(!recovery);
        form.reset('code');
        form.clearErrors('code');
        setTimeout(() => codeInput.current?.focus(), 0);
    }

    function submit(event) {
        event.preventDefault();
        form.post('/member/login', {
            onError: errors => {
                if (!errors.code) {
                    setVerifying(false);
                    form.reset('password', 'code');
                    return;
                }

                // The first challenge asks for a code before the user has entered one.
                if (!verifying) form.clearErrors('code');
                setVerifying(true);
                form.reset('code');
                codeInput.current?.focus();
            },
        });
    }

    return (
        <>
            <Head title={verifying ? 'Verifikasi dua langkah' : 'Masuk'} />
            <main className="login-layout">
                <section className="login-content">
                    <Brand />
                    {verifying ? <>
                        <div className="login-heading verification-heading">
                            <h1>Verifikasi dua langkah</h1>
                            <p>{recovery
                                ? <>Masukkan salah satu kode pemulihan untuk <strong>{form.data.email}</strong>. Kode hanya berlaku satu kali.</>
                                : <>Masukkan kode 6 digit dari Google Authenticator untuk <strong>{form.data.email}</strong>.</>}</p>
                        </div>
                        <form key={recovery ? 'recovery' : 'verification'} onSubmit={submit}>
                            {recovery ? <div className="auth-code">
                                <label htmlFor="recovery-code">Kode pemulihan</label>
                                <input ref={codeInput} id="recovery-code" name="code" type="text" dir="ltr" autoFocus
                                    autoComplete="off" autoCapitalize="none" spellCheck={false} maxLength={14}
                                    placeholder="xxxxx-xxxxx" required readOnly={form.processing}
                                    value={form.data.code} aria-invalid={Boolean(form.errors.code)}
                                    aria-describedby={form.errors.code ? 'recovery-error' : undefined}
                                    onChange={event => changeField('code', event.target.value)} />
                                {form.errors.code && <p id="recovery-error" role="alert" className="form-error">{form.errors.code}</p>}
                            </div> : <AuthenticatorCode ref={codeInput} autoFocus readOnly={form.processing}
                                value={form.data.code} error={form.errors.code}
                                onChange={code => changeField('code', code)} />}
                            <button className="primary" disabled={form.processing || (recovery ? form.data.code.replace(/[\s-]/g, '').length < 10 : form.data.code.length !== 6)}>
                                {form.processing ? 'Memeriksa…' : 'Verifikasi dan masuk'}
                            </button>
                        </form>
                        <div className="login-footer-link">
                            <button type="button" disabled={form.processing} onClick={switchMethod}>
                                {recovery ? 'Gunakan kode Google Authenticator' : 'Gunakan kode pemulihan'}
                            </button>
                        </div>
                        <div className="login-footer-link">
                            <button type="button" disabled={form.processing} onClick={backToLogin}>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <path d="M20 12H4m7-7-7 7 7 7" />
                                </svg>
                                Kembali ke login
                            </button>
                        </div>
                    </> : <>
                        <div className="login-heading">
                            <h1>Masuk ke Training SME</h1>
                        </div>
                        <form key="credentials" onSubmit={submit}>
                            <label htmlFor="email">Alamat email</label>
                            <input
                                id="email"
                                name="email"
                                type="email"
                                autoComplete="username"
                                placeholder="nama@otsuka.co.id"
                                value={form.data.email}
                                required
                                onChange={(event) => changeField('email', event.target.value)}
                                aria-invalid={form.errors.email ? true : undefined}
                                aria-describedby={form.errors.email ? 'email-error' : undefined}
                            />
                            {form.errors.email && <p id="email-error" className="form-error" role="alert">{form.errors.email}</p>}

                            <label htmlFor="password">Kata sandi</label>
                            <input
                                id="password"
                                name="password"
                                type="password"
                                autoComplete="current-password"
                                placeholder="Masukkan kata sandi"
                                value={form.data.password}
                                required
                                onChange={(event) => changeField('password', event.target.value)}
                                aria-invalid={form.errors.password ? true : undefined}
                                aria-describedby={form.errors.password ? 'password-error' : undefined}
                            />
                            {form.errors.password && <p id="password-error" className="form-error" role="alert">{form.errors.password}</p>}
                            {form.errors.throttle && <p className="form-error" role="alert">{form.errors.throttle}</p>}
                            <button className="primary" disabled={form.processing}>
                                {form.processing ? 'Memeriksa…' : 'Masuk'}
                            </button>
                        </form>
                        <div className="login-footer-link"><Link href="/member/lupa-kata-sandi">Lupa kata sandi?</Link></div>
                    </>}
                </section>
                <aside className="login-note">
                    <strong>Training SME<br />Otsuka</strong>
                </aside>
            </main>
        </>
    );
}

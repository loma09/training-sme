import { Head, Link, useForm } from '@inertiajs/react';
import { Brand } from '../Shell';

export default function Login() {
    const form = useForm({ email: '', password: '', code: '' });

    function changeField(field, value) {
        form.setData(field, value);
        if (field === 'email') form.clearErrors('code');
        form.clearErrors(field);
    }

    return (
        <>
            <Head title="Masuk" />
            <main className="login-layout">
                <section className="login-content">
                    <Brand />
                    <div className="login-heading">
                        <h1>Masuk ke Training SME</h1>
                    </div>
                    <form onSubmit={(event) => { event.preventDefault(); form.post('/member/login', { onError: (errors) => { if (!errors.code) form.reset('password'); form.reset('code'); } }); }}>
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

                        {form.errors.code && <>
                            <label htmlFor="code">Kode Google Authenticator</label>
                            <input id="code" autoFocus inputMode="numeric" autoComplete="one-time-code" required pattern="[0-9]{6}" maxLength={6}
                                value={form.data.code} onChange={event => form.setData('code', event.target.value)} />
                            <p role="alert" className="form-error">{form.errors.code}</p>
                        </>}
                        {form.errors.throttle && <p className="form-error" role="alert">{form.errors.throttle}</p>}
                        <button className="primary" disabled={form.processing}>
                            {form.processing ? 'Memeriksa…' : 'Masuk'}
                        </button>
                    </form>
                    <div className="login-footer-link"><Link href="/member/lupa-kata-sandi">Lupa kata sandi?</Link></div>
                </section>
                <aside className="login-note">
                    <strong>Training SME<br />Otsuka</strong>
                </aside>
            </main>
        </>
    );
}

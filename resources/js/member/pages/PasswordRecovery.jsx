import { Head, Link, useForm } from '@inertiajs/react';
import { Brand } from '../Shell';
import PasswordFields from '../PasswordFields';

export default function PasswordRecovery({ mode, email = '', token = '' }) {
    const resetting = mode === 'reset';
    const form = useForm(resetting ? { email, token, password: '', password_confirmation: '' } : { email });
    const title = resetting ? 'Buat kata sandi baru' : 'Lupa kata sandi';

    function submit(event) {
        event.preventDefault();
        form.post(resetting ? '/member/reset-kata-sandi' : '/member/lupa-kata-sandi');
    }

    return (
        <>
            <Head title={title}><meta name="referrer" content="no-referrer" /></Head>
            <main className="login-layout">
                <section className="login-content">
                    <Brand />
                    <div className="login-heading">
                        <h1>{title}</h1>
                        {!resetting && <p>{mode === 'sent'
                            ? 'Jika email terdaftar dan akunnya mendukung reset mandiri, tautan reset akan dikirim. Hubungi pengelola akun jika email tidak sampai.'
                            : 'Masukkan alamat email yang kamu pakai untuk masuk.'}</p>}
                    </div>
                    {mode === 'request' && <p>Atasan dan Super Admin dapat menghubungi IT untuk pemulihan akun.</p>}
                    {mode !== 'sent' && (
                        <form className={resetting ? "password-form" : undefined} onSubmit={submit}>
                            <div className="password-field">
                                <label htmlFor="email">Alamat email</label>
                                <input id="email" name="email" type="email" autoComplete="username" required
                                    value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} />
                            </div>
                            {resetting && <PasswordFields form={form} />}
                            {form.errors.throttle && <p className="form-error" role="alert">{form.errors.throttle}</p>}
                            {(form.errors.email || form.errors.token) && (
                                <p className="form-error" role="alert">{form.errors.email || form.errors.token}</p>
                            )}
                            <button className="primary" disabled={form.processing}>
                                {form.processing ? 'Memproses…' : resetting ? 'Simpan kata sandi' : 'Kirim tautan reset'}
                            </button>
                        </form>
                    )}
                    <div className="login-footer-link"><Link href="/member/login">Kembali ke halaman masuk</Link></div>
                </section>
                <aside className="login-note"><strong>Training SME<br />Otsuka</strong></aside>
            </main>
        </>
    );
}

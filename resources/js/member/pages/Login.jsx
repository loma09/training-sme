import { Head, useForm } from '@inertiajs/react';
import { Brand } from '../Shell';

export default function Login() {
    const form = useForm({ email: '', password: '' });

    function changeField(field, value) {
        form.setData(field, value);
        form.clearErrors(field);
    }

    return (
        <>
            <Head title="Masuk" />
            <main className="login-layout">
                <section className="login-content">
                    <Brand />
                    <div className="login-heading">
                        <h1>Masuk ke portal belajar</h1>
                        <p>Gunakan akun karyawan Otsuka untuk membuka materi dan post-test Anda.</p>
                    </div>
                    <form onSubmit={(event) => { event.preventDefault(); form.post('/member/login', { onFinish: () => form.reset('password') }); }}>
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

                        <button className="primary" disabled={form.processing}>
                            {form.processing ? 'Memeriksa…' : 'Masuk'}
                        </button>
                    </form>
                    <div className="login-footer-link">
                        <span>HR atau SME pendamping?</span>
                        <a href="/admin/login">Buka Panel Admin</a>
                    </div>
                </section>
                <aside className="login-note">
                    <strong>Training SME<br />Otsuka</strong>
                    <p>Materi pelatihan terverifikasi HR dan evaluasi pemahaman dalam satu tempat.</p>
                </aside>
            </main>
        </>
    );
}

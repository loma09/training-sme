import { Head, Link, useForm } from '@inertiajs/react';
import { Brand } from '../Shell';
import PasswordFields from '../PasswordFields';

export default function PasswordSetup() {
    const form = useForm({ password: '', password_confirmation: '' });

    function submit(event) {
        event.preventDefault();
        form.post('/member/kata-sandi-baru', { onSuccess: () => form.reset() });
    }

    return (
        <>
            <Head title="Buat kata sandi baru" />
            <main className="login-layout">
                <section className="login-content">
                    <Brand />
                    <div className="login-heading">
                        <h1>Buat kata sandi baru</h1>
                        <p>Pilih kata sandi yang berbeda dari kata sandi awal.</p>
                    </div>
                    <form className="password-form" onSubmit={submit}>
                        <PasswordFields form={form} />
                        {form.errors.throttle && <p className="form-error" role="alert">{form.errors.throttle}</p>}
                        <button className="primary" disabled={form.processing}>
                            {form.processing ? 'Menyimpan…' : 'Simpan kata sandi'}
                        </button>
                    </form>
                    <div className="login-footer-link">
                        <Link href="/member/logout" method="post" as="button" className="password-exit">Keluar</Link>
                    </div>
                </section>
                <aside className="login-note">
                    <strong>Training SME<br />Otsuka</strong>
                </aside>
            </main>
        </>
    );
}

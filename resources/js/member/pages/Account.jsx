import { Link, useForm } from '@inertiajs/react';
import Shell from '../Shell';

export default function Account({ profile, twoFactorEnabled, twoFactorRecoveryRemaining }) {
    const form = useForm({ whatsapp_number: profile.whatsapp_number ?? '' });
    const initials = profile.name.trim().split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase();
    const details = [
        ['NIK', profile.employee_number],
        ['Peran akun', profile.role],
        ['Departemen', profile.department],
        ['Jabatan', profile.position],
        ['Tim', profile.team],
        ['Atasan langsung', profile.manager],
    ];

    function save(event) {
        event.preventDefault();
        form.patch('/member/akun', {
            preserveScroll: true,
            onSuccess: ({ props }) => {
                const number = props.profile.whatsapp_number ?? '';
                form.setData('whatsapp_number', number);
                form.setDefaults({ whatsapp_number: number });
            },
        });
    }

    return <Shell title="Akun Saya" className="workflow account-page">
        <h1>Akun Saya</h1>
        <article className="account-sheet">
            <header className="account-identity">
                <span aria-hidden="true">{initials}</span>
                <div>
                    <h2>{profile.name}</h2>
                    <p>{profile.email}</p>
                </div>
            </header>
            <div className="account-columns">
                <section>
                    <h2>Data karyawan</h2>
                    <dl>
                        {details.map(([label, value]) => <div key={label}>
                            <dt>{label}</dt>
                            <dd>{value || '—'}</dd>
                        </div>)}
                    </dl>
                    <p>Hubungi HR jika data karyawan perlu diperbarui.</p>
                </section>
                <div>
                    <form onSubmit={save}>
                        <h2>Kontak pribadi</h2>
                        <label htmlFor="whatsapp">Nomor WhatsApp <span>(opsional)</span></label>
                        <input id="whatsapp" type="tel" autoComplete="tel" placeholder="Contoh 081234567890"
                            maxLength={17} value={form.data.whatsapp_number} readOnly={form.processing}
                            aria-invalid={Boolean(form.errors.whatsapp_number)} aria-describedby="contact-help contact-feedback"
                            onChange={e => {
                                form.clearErrors('whatsapp_number');
                                form.setData('whatsapp_number', e.target.value);
                            }} />
                        <p id="contact-help">HR dapat menghubungi Anda lewat nomor ini. Pengingat training dikirim melalui email dan notifikasi aplikasi.</p>
                        <button type="submit" disabled={form.processing || !form.isDirty}>
                            {form.processing ? 'Menyimpan…' : 'Simpan perubahan'}
                        </button>
                        <div id="contact-feedback" aria-live="polite">
                            {form.errors.whatsapp_number && <p className="form-error">{form.errors.whatsapp_number}</p>}
                            {form.recentlySuccessful && !form.isDirty && <p>Kontak tersimpan.</p>}
                        </div>
                    </form>
                    {twoFactorEnabled !== null && <section className="account-security">
                        <h2>Keamanan akun</h2>
                        <p>
                            Verifikasi dua langkah {twoFactorEnabled ? 'aktif' : 'belum aktif'}.
                            {twoFactorRecoveryRemaining !== null && ` Sisa ${twoFactorRecoveryRemaining} kode pemulihan.`}
                        </p>
                        <Link href="keamanan">Kelola Google Authenticator <span aria-hidden="true">→</span></Link>
                    </section>}
                </div>
            </div>
        </article>
    </Shell>;
}

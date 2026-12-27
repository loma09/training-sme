import { useForm } from '@inertiajs/react';
import Shell from '../Shell';

export default function TwoFactor({ qr }) {
    const form = useForm({ password: '', code: '', enable: Boolean(qr) });
    function submit(event) {
        event.preventDefault();
        form.transform(data => ({ ...data, enable: Boolean(qr) }));
        form.post('/member/keamanan', { onFinish: () => form.reset('password', 'code') });
    }
    return <Shell title="Keamanan akun" className="workflow">
        <h1>Verifikasi dua langkah</h1>
        <section className="ledger">
            <h2>Google Authenticator · {qr ? 'Belum aktif' : 'Aktif'}</h2>
            {qr ? <>
                <p>Pilih Tambah akun di Google Authenticator dan pindai kode ini. Simpan QR hanya untuk diri sendiri.</p>
                <img className="check-qr" src={qr} alt="QR untuk memasangkan akun" />
            </> : <p>Kode 6 digit diperlukan saat masuk. Untuk menonaktifkannya, konfirmasi dengan kata sandi dan kode baru.</p>}
            <form className="fields" onSubmit={submit}>
                <label>Kata sandi saat ini<input type="password" autoComplete="current-password" required value={form.data.password} onChange={e => form.setData('password', e.target.value)} /></label>
                <label>Kode 6 digit<input inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" required value={form.data.code} onChange={e => form.setData('code', e.target.value)} /></label>
                <button disabled={form.processing}>{qr ? 'Aktifkan' : 'Nonaktifkan'}</button>
            </form>
            {Object.values(form.errors).map(error => <p role="alert" key={error} className="form-error">{error}</p>)}
            <p className="recovery-hint">Jika perangkat Google Authenticator hilang atau terhapus, hubungi Super Admin (atau IT melalui perintah server <code>training:reset-2fa</code>) untuk mereset 2FA akun ini.</p>
        </section>
    </Shell>;
}

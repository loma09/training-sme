import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatorCode from '../AuthenticatorCode';
import Shell from '../Shell';

function RecoveryCodes({ codes }) {
    const [copied, setCopied] = useState(false);
    const text = codes.join('\n');

    async function copy() {
        try {
            await navigator.clipboard.writeText(text);
            setCopied(true);
        } catch {
            setCopied(false);
        }
    }

    function download() {
        const url = URL.createObjectURL(new Blob([`Kode pemulihan Training SME\nSetiap kode hanya bisa dipakai satu kali.\n\n${text}\n`], { type: 'text/plain' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = 'kode-pemulihan-training-sme.txt';
        link.click();
        URL.revokeObjectURL(url);
    }

    return <section className="ledger recovery-panel" aria-labelledby="recovery-title">
        <h2 id="recovery-title">Simpan kode pemulihan Anda</h2>
        <p>Kode ini hanya tampil sekali. Pakai salah satunya saat login jika Google Authenticator tidak bisa diakses. Setiap kode hanya berlaku satu kali.</p>
        <ul className="recovery-codes">
            {codes.map(code => <li key={code}><code>{code}</code></li>)}
        </ul>
        <div className="fields">
            <button type="button" className="secondary" onClick={copy}>{copied ? 'Tersalin' : 'Salin semua'}</button>
            <button type="button" className="secondary" onClick={download}>Unduh .txt</button>
        </div>
        <p className="recovery-hint">Simpan di pengelola kata sandi atau tempat aman. Jangan simpan bersama kata sandi akun di catatan yang mudah dibaca orang lain.</p>
    </section>;
}

function Regenerate() {
    const form = useForm({ password: '', code: '' });

    function submit(event) {
        event.preventDefault();
        form.post('/member/keamanan/kode-pemulihan', { onFinish: () => form.reset('password', 'code') });
    }

    return <details className="recovery-regenerate">
        <summary>Buat kode pemulihan baru</summary>
        <p>Semua kode lama langsung tidak berlaku. Konfirmasi dengan kata sandi dan kode dari Google Authenticator.</p>
        <form className="fields" onSubmit={submit}>
            <label>Kata sandi saat ini<input type="password" autoComplete="current-password" required value={form.data.password} onChange={e => form.setData('password', e.target.value)} /></label>
            <AuthenticatorCode id="regenerate-code" value={form.data.code} error={form.errors.code} readOnly={form.processing}
                onChange={code => {
                    form.setData('code', code);
                    form.clearErrors('code');
                }} />
            <button disabled={form.processing || form.data.code.length !== 6}>Buat kode baru</button>
        </form>
        {form.errors.password && <p role="alert" className="form-error">{form.errors.password}</p>}
    </details>;
}

export default function TwoFactor({ qr, recoveryCodes, recoveryRemaining, recoveryLowAt }) {
    const form = useForm({ password: '', code: '', enable: Boolean(qr) });
    const low = recoveryRemaining !== null && recoveryRemaining <= recoveryLowAt;

    function submit(event) {
        event.preventDefault();
        form.transform(data => ({ ...data, enable: Boolean(qr) }));
        form.post('/member/keamanan', { onFinish: () => form.reset('password', 'code') });
    }

    return <Shell title="Keamanan akun" className="workflow">
        <Link className="account-back" href="akun">← Akun Saya</Link>
        <h1>Verifikasi dua langkah</h1>
        {recoveryCodes?.length > 0 && <RecoveryCodes codes={recoveryCodes} />}
        <section className="ledger">
            <h2>Google Authenticator · {qr ? 'Belum aktif' : 'Aktif'}</h2>
            {qr ? <>
                <p>Pilih Tambah akun di Google Authenticator dan pindai kode ini. Simpan QR hanya untuk diri sendiri.</p>
                <img className="check-qr" src={qr} alt="QR untuk memasangkan akun" />
            </> : <p>Kode 6 digit diperlukan saat masuk. Untuk menonaktifkannya, konfirmasi dengan kata sandi dan kode baru.</p>}
            <form className="fields" onSubmit={submit}>
                <label>Kata sandi saat ini<input type="password" autoComplete="current-password" required value={form.data.password} onChange={e => form.setData('password', e.target.value)} /></label>
                <AuthenticatorCode value={form.data.code} error={form.errors.code} readOnly={form.processing}
                    onChange={code => {
                        form.setData('code', code);
                        form.clearErrors('code');
                    }} />
                <button disabled={form.processing || form.data.code.length !== 6}>{qr ? 'Aktifkan' : 'Nonaktifkan'}</button>
            </form>
            {Object.entries(form.errors).filter(([field]) => field !== 'code').map(([field, error]) => <p role="alert" key={field} className="form-error">{error}</p>)}
            {qr && <p className="recovery-hint">Setelah aktif, Anda akan mendapat 8 kode pemulihan untuk berjaga-jaga jika ponsel hilang.</p>}
        </section>
        {!qr && <section className="ledger">
            <h2>Kode pemulihan · sisa {recoveryRemaining}</h2>
            {low && <p role="alert" className="recovery-warning">{recoveryRemaining === 0 ? 'Semua kode pemulihan sudah terpakai.' : 'Kode pemulihan hampir habis.'} Buat kode baru supaya Anda tidak terkunci.</p>}
            <p>Saat login, pilih Gunakan kode pemulihan lalu masukkan salah satu kode. Jika kode ikut hilang, hubungi Super Admin untuk mereset 2FA akun ini.</p>
            <Regenerate />
        </section>}
    </Shell>;
}

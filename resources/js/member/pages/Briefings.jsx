import { useForm, router } from '@inertiajs/react';
import { useState } from 'react';
import Shell from '../Shell';

function Session({ session, url }) {
    const form = useForm({});
    const [showQR, setShowQR] = useState(false);
    function record(action, member) {
        if (action === 'cancel' && !confirm('Batalkan sesi ini untuk semua peserta?')) return;
        form.transform(() => action === 'cancel' ? { action } : { action, member });
        form.post(url + '/' + session.id, { preserveScroll: true });
    }
    return <section className="ledger">
        <div className="ledger-line">
            <div>
                <h2>{session.start} – {session.end} WIB</h2>
                <p>{session.location} · {session.sme} {session.cancelled && '· Dibatalkan'}</p>
            </div>
            <div className="fields">
                {session.qr && <button onClick={() => setShowQR(!showQR)}>{showQR ? 'Tutup QR' : 'Tampilkan QR'}</button>}
                {session.canCancel && <button className="secondary" disabled={form.processing} onClick={() => record('cancel')}>Batalkan sesi</button>}
            </div>
        </div>
        {session.qr && showQR && <figure><img className="check-qr" alt="Pindai QR kehadiran" src={session.qr} /><figcaption>Pindai dengan kamera ponsel, lalu konfirmasi kehadiran sebelum sesi berakhir.</figcaption></figure>}
        {Object.values(form.errors).map(e => <p key={e} role="alert" className="form-error">{e}</p>)}
        {session.members.map(m => <div key={m.id} className="ledger-line">
            <strong>{m.name}{m.repeat && ' · Ulang'}</strong>
            {session.canRecord ? <div className="fields">
                {['present','absent'].map(action => <button key={action} className={m.attendance === action ? '' : 'secondary'}
                    disabled={form.processing || m.attendance === action} aria-pressed={m.attendance === action}
                    onClick={() => record(action, m.id)}>{action === 'present' ? 'Hadir' : 'Tidak hadir'}</button>)}
            </div> : <span>{m.attendance === 'present' ? 'Hadir' : m.attendance === 'absent' ? 'Tidak hadir' : '—'}</span>}
        </div>)}
    </section>;
}

export default function Briefings({ title, url, backHref, sessions, eligible, canEdit, hasApprovedMaterials = true, isSme }) {
    const form = useForm({ start: '', minutes: 60, location: '', members: [] });
    function toggle(id) {
        form.setData('members', form.data.members.includes(id) ? form.data.members.filter(i => i !== id) : [...form.data.members, id]);
    }
    return <Shell title="Sosialisasi" className="workflow">
        {backHref && (
            <a href={backHref} className="crumb">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="m15 18-6-6 6-6" />
                </svg>
                Kembali ke Batch Training
            </a>
        )}
        <h1>Sosialisasi peserta</h1>
        <p className="workflow-subtitle">{title}</p>
        {isSme && !canEdit && <p className="schedule-notice">HR perlu mencatat kehadiran Anda sebelum sesi dapat dijadwalkan.</p>}
        {canEdit && !hasApprovedMaterials && <p className="schedule-notice">Unggah dan tunggu persetujuan HR pada minimal satu materi sebelum menjadwalkan sesi sosialisasi.</p>}
        {canEdit && hasApprovedMaterials && (eligible.length ? <form className="ledger" onSubmit={e => {
            e.preventDefault();
            form.post(url, { onSuccess: () => form.reset() });
        }}>
            <h2>Jadwalkan sesi</h2>
            <p>Pilih peserta yang perlu hadir. Setelah sesi dibatalkan, peserta bisa dijadwalkan ulang.</p>
            <div className="choices">
                {eligible.map(item => <label key={item.id}><input type="checkbox" checked={form.data.members.includes(item.id)} onChange={() => toggle(item.id)}/>
                    {item.name} · {item.reason}</label>)}
            </div>
            <div className="fields">
                <label>Mulai (WIB)<input type="datetime-local" required value={form.data.start} onChange={e => form.setData('start',e.target.value)} /></label>
                <label>Durasi (menit)<input type="number" min="5" max="480" required value={form.data.minutes} onChange={e => form.setData('minutes',e.target.value)} /></label>
                <label>Lokasi<input required maxLength={150} value={form.data.location} onChange={e => form.setData('location',e.target.value)} /></label>
                <button disabled={form.processing || !form.data.members.length}>Simpan jadwal</button>
            </div>
            {Object.values(form.errors).map(e => <p key={e} role="alert" className="form-error">{e}</p>)}
        </form> : <p className="schedule-notice">Tidak ada peserta yang perlu dijadwalkan saat ini.</p>)}
        <div className="ledger-line"><h2>Riwayat sesi</h2><button className="secondary" onClick={() => router.reload()}>Perbarui jadwal & QR</button></div>
        {!sessions.length && <p>Belum ada sesi.</p>}
        {sessions.map(session => <Session key={session.id} session={session} url={url}/>)}
    </Shell>;
}

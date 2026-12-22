import { Link, useForm } from '@inertiajs/react';
import Shell from '../Shell';
import { useState } from 'react';

function date(value) {
    return new Date(value.slice(0, 10) + 'T00:00:00').toLocaleDateString('id-ID', { day:'numeric', month:'short', year:'numeric' });
}

const states = ['Terlambat', 'Perlu penilaian', 'Evaluasi terjadwal', 'Dalam pelatihan', 'Terjadwal', 'Lulus sebelum evaluasi', 'Selesai'];

function Review({ task }) {
    const form = useForm({ rating: '', observation: '' });
    return <div className="review-month">
        <h3>Bulan {task.month}</h3>
        <p>{date(task.opens)} – {date(task.due)}</p>
        <strong data-status={task.status}>{task.status}{task.completed && ' · ' + date(task.completed) + ' · ' + task.rating + '/5'}</strong>
        {task.observation && <p>{task.observation}</p>}
        {task.href && <form onSubmit={e => {
            e.preventDefault();
            if (confirm('Kirim penilaian bulan ' + task.month + '? Nilai yang dikirim akan dikunci.')) form.post(task.href, { preserveScroll: true });
        }}>
            <label>Penerapan di tempat kerja
                <select required value={form.data.rating} onChange={e => form.setData('rating', e.target.value)}>
                    <option value="">Pilih penilaian</option>
                    {['Belum diterapkan','Jarang','Kadang-kadang','Sering','Konsisten'].map((text,i) => <option key={i} value={i+1}>{i+1} · {text}</option>)}
                </select>
            </label>
            <label>Contoh perilaku
                <textarea rows={3} minLength={5} maxLength={1500} required value={form.data.observation} onChange={e => form.setData('observation', e.target.value)} />
            </label>
            {Object.values(form.errors).map(e => <p role="alert" key={e} className="form-error">{e}</p>)}
            <button disabled={form.processing}>Kirim penilaian</button>
        </form>}
    </div>;
}

export default function Compliance({ rows, filters, counts, page, total }) {
    const form = useForm(filters);
    const [expanded, setExpanded] = useState(() => rows.filter(row => row.tasks.some(t => t.href)).map(row => row.id));
    const query = new URLSearchParams(filters).toString();
    const base = '/member/kepatuhan';
    return <Shell title="Kepatuhan & evaluasi" className="workflow">
        <h1>Kepatuhan & evaluasi</h1>
        <div className="ledger-line">
            <p aria-live="polite">{total} penugasan · {counts['Terlambat'] || 0} terlambat · {counts['Perlu penilaian'] || 0} perlu penilaian · {counts.Selesai || 0} selesai</p>
            <div className="fields"><a href={base + '/xlsx?' + query}>Unduh Excel</a><a href={base + '/pdf?' + query}>Unduh PDF</a></div>
        </div>
        <form className="fields" onSubmit={e => { e.preventDefault(); form.get(base); }}>
            <label>Cari peserta, departemen atau training<input type="search" maxLength={150} value={form.data.q} onChange={e => form.setData('q',e.target.value)} /></label>
            <label>Status<select value={form.data.status} onChange={e => form.setData('status',e.target.value)}>
                <option value="">Semua status</option>
                {states.map(s => <option key={s}>{s}</option>)}
            </select></label>
            <button disabled={form.processing}>Terapkan</button>
        </form>
        {!rows.length && <p className="schedule-notice">Tidak ada penugasan yang sesuai.</p>}
        {rows.map(row => <details className="ledger" key={row.id} open={expanded.includes(row.id)} onToggle={event => {
            const open = event.currentTarget.open;
            setExpanded(ids => ids.includes(row.id) === open ? ids : open ? [...ids, row.id] : ids.filter(id => id !== row.id));
        }}>
            <summary><strong>{row.member} · {row.batch}</strong> <span data-status={row.status}>{row.status}</span></summary>
            <p>{[row.department, row.manager, row.sme].filter(Boolean).join(' · ')}</p>
            <p>Training {date(row.date)} · {row.deadline ? 'Tenggat ' + date(row.deadline) : 'Tanpa tenggat'} · Waktu WIB</p>
            <div className="review-grid">
                <div><h3>Sosialisasi</h3>{row.attendance.map((text,i) => <p key={i}>{text}</p>)}</div>
                <div><h3>Post-test · {row.test}</h3><p>Nilai minimal {row.threshold}</p>{row.scores.map((text,i) => <p key={i}>{text}</p>)}</div>
            </div>
            {row.tasks.length > 0 && <div className="review-grid">{row.tasks.map(task => <Review key={task.month} task={task}/>)}</div>}
        </details>)}
        {total > 20 && <nav className="fields">
            {page > 1 && <Link href={base + '?' + query + '&page=' + (page-1)}>Sebelumnya</Link>}
            <span>Halaman {page} dari {Math.ceil(total/20)}</span>
            {page * 20 < total && <Link href={base + '?' + query + '&page=' + (page+1)}>Berikutnya</Link>}
        </nav>}
    </Shell>;
}

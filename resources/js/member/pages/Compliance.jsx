import { Link, useForm, usePage } from '@inertiajs/react';
import Shell from '../Shell';
import { useState } from 'react';

function date(value) {
    return new Date(value.slice(0, 10) + 'T00:00:00').toLocaleDateString('id-ID', { day:'numeric', month:'short', year:'numeric' });
}

const states = ['Terlambat', 'Perlu pembinaan', 'Perlu penilaian', 'Evaluasi terjadwal', 'Dalam pelatihan', 'Terjadwal', 'Lulus sebelum evaluasi', 'Selesai'];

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

export default function Compliance({ rows, filters, counts, page, total, teams, categories }) {
    const form = useForm(filters);
    const [expanded, setExpanded] = useState(() => rows.filter(row => row.tasks.some(t => t.href)).map(row => row.id));
    const query = new URLSearchParams(filters).toString();
    const base = usePage().url.split('?')[0];
    return <Shell title="Kepatuhan & evaluasi" className="workflow">
        <h1>Kepatuhan & evaluasi</h1>
        <div className="ledger-line">
            <p aria-live="polite">
                {total} penugasan · {counts['Terlambat'] || 0} terlambat · {counts['Perlu pembinaan'] || 0} perlu pembinaan · {counts['Perlu penilaian'] || 0} perlu penilaian · {counts.Selesai || 0} selesai
            </p>
            <div className="fields"><a className="export-btn" href={'/member/kepatuhan/xlsx?' + query}>Unduh Excel</a><a className="export-btn" href={'/member/kepatuhan/pdf?' + query}>Unduh PDF</a></div>
        </div>
        <form className="fields" onSubmit={e => { e.preventDefault(); form.get(base); }}>
            <label>Cari peserta, departemen atau training<input type="search" maxLength={150} value={form.data.q} onChange={e => form.setData('q',e.target.value)} /></label>
            <label>Tim saat ini<select value={form.data.team} onChange={e => form.setData('team', e.target.value)}>
                <option value="">Semua tim</option>
                {teams.map(team => <option key={team.id} value={team.id}>{team.label}</option>)}
            </select></label>
            <label>Kategori training<select value={form.data.category} onChange={e => form.setData('category', e.target.value)}>
                <option value="">Semua kategori</option>
                {categories.map(category => <option key={category.id} value={category.id}>{category.label}</option>)}
            </select></label>
            <label>Status<select value={form.data.status} onChange={e => form.setData('status',e.target.value)}>
                <option value="">Semua status</option>
                {states.map(s => <option key={s}>{s}</option>)}
            </select></label>
            <button disabled={form.processing}>Terapkan</button>
            {Object.values(filters).some(Boolean) && <Link href={base}>Hapus filter</Link>}
        </form>
        {!rows.length && <p className="schedule-notice">Tidak ada penugasan yang sesuai.</p>}
        {rows.map(row => <details className="ledger" key={row.id} open={expanded.includes(row.id)} onToggle={event => {
            const open = event.currentTarget.open;
            setExpanded(ids => ids.includes(row.id) === open ? ids : open ? [...ids, row.id] : ids.filter(id => id !== row.id));
        }}>
            <summary><strong>{row.member} · {row.batch}</strong> <span data-status={row.status}>{row.status}</span></summary>
            <p>{[row.department, row.team && 'Tim ' + row.team, row.category && 'Kategori ' + row.category].filter(Boolean).join(' · ')}</p>
            <p>Atasan {row.manager} · SME {row.sme}</p>
            <p>Training {date(row.date)} · {row.deadline ? 'Tenggat ' + date(row.deadline) : 'Tanpa tenggat'} · Waktu WIB{row.averageRating !== null && row.averageRating !== undefined ? ` · Rata-rata evaluasi ${row.averageRating}/5` : ''}</p>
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

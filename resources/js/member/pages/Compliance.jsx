import { Link, useForm, usePage } from '@inertiajs/react';
import Shell from '../Shell';
import { useState } from 'react';

import { Coaching, Review, date } from '../Evaluation';

const states = ['Terlambat', 'Perlu pembinaan', 'Perlu penilaian', 'Evaluasi terjadwal', 'Dalam pelatihan', 'Terjadwal', 'Lulus sebelum evaluasi', 'Selesai'];

export default function Compliance({ today, rows, filters, counts, page, total, teams, categories }) {
    const form = useForm(filters);
    const [expanded, setExpanded] = useState(() => rows.filter(row => row.coaching?.href || row.tasks.some(t => t.href)).map(row => row.id));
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
            <summary><strong>{row.member} · {row.batch}</strong> <span data-status={row.coaching?.late ? 'Terlambat' : row.status}>
                {row.coaching?.completed ? 'Pembinaan selesai' : row.coaching?.late ? 'Pembinaan terlambat' : row.coaching?.plan ? 'Pembinaan berjalan' : row.status}
            </span></summary>
            <p>{[row.department, row.team && 'Tim ' + row.team, row.category && 'Kategori ' + row.category].filter(Boolean).join(' · ')}</p>
            <p>Atasan {row.manager} · SME {row.sme}</p>
            <p>Training {date(row.date)} · {row.deadline ? 'Tenggat ' + date(row.deadline) : 'Tanpa tenggat'} · Waktu WIB{row.averageRating !== null && row.averageRating !== undefined ? ` · Rata-rata evaluasi ${row.averageRating}/5` : ''}</p>
            <div className="review-grid">
                <div><h3>Sosialisasi</h3>{row.attendance.map((text,i) => <p key={i}>{text}</p>)}</div>
                <div><h3>Post-test · {row.test}</h3><p>Nilai minimal {row.threshold}</p>{row.scores.map((text,i) => <p key={i}>{text}</p>)}</div>
            </div>
            {row.tasks.length > 0 && <div className="review-grid">{row.tasks.map(task => <Review key={task.month} task={task}/>)}</div>}
            {row.coaching && <Coaching key={row.coaching.plan ? 'result' : 'plan'} coaching={row.coaching} today={today} />}
        </details>)}
        {total > 20 && <nav className="fields">
            {page > 1 && <Link href={base + '?' + query + '&page=' + (page-1)}>Sebelumnya</Link>}
            <span>Halaman {page} dari {Math.ceil(total/20)}</span>
            {page * 20 < total && <Link href={base + '?' + query + '&page=' + (page+1)}>Berikutnya</Link>}
        </nav>}
    </Shell>;
}

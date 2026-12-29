import { useForm } from '@inertiajs/react';

export function date(value) {
    return new Date(value.slice(0, 10) + 'T00:00:00').toLocaleDateString('id-ID', { day:'numeric', month:'short', year:'numeric' });
}

export function Review({ task, onSaved }) {
    const form = useForm({ rating: '', observation: '' });
    return <div className="review-month">
        <h3>Bulan {task.month}</h3>
        <p>{date(task.opens)} – {date(task.due)}</p>
        <strong data-status={task.status}>{task.status}{task.completed && ' · ' + date(task.completed) + ' · ' + task.rating + '/5'}</strong>
        {task.observation && <p>{task.observation}</p>}
        {task.href && <form onSubmit={e => {
            e.preventDefault();
            if (confirm('Kirim penilaian bulan ' + task.month + '? Nilai yang dikirim akan dikunci.')) form.post(task.href, { preserveScroll: true, onSuccess: onSaved });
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

export function Coaching({ coaching, today, onSaved }) {
    const planning = !coaching.plan;
    const form = useForm(planning ? { phase: 'plan', plan: '', due: '' } : { phase: 'result', result: '' });
    const status = coaching.completed ? 'Selesai' : coaching.late ? 'Terlambat' : planning ? 'Belum direncanakan' : 'Berjalan';

    return <section className="review-month coaching">
        <h3>Pembinaan · Bulan 3</h3>
        <strong data-status={status}>{status}</strong>
        {coaching.plan && <>
            <p><b>Rencana perbaikan</b> · {coaching.plan}</p>
            <p>Target {date(coaching.due)}</p>
        </>}
        {coaching.completed && <p><b>Hasil pada {date(coaching.completed)}</b> · {coaching.result}</p>}
        {coaching.href && <form onSubmit={event => {
            event.preventDefault();
            form.post(coaching.href, { preserveScroll: true, onSuccess: onSaved });
        }}>
            {planning ? <>
                <label>Apa yang perlu diperbaiki?
                    <textarea required rows={3} minLength={5} maxLength={1500} value={form.data.plan}
                        onChange={event => form.setData('plan', event.target.value)} />
                </label>
                <label>Target selesai (WIB)
                    <input required type="date" min={today} value={form.data.due} onChange={event => form.setData('due', event.target.value)} />
                </label>
            </> : <label>Hasil pembinaan
                <textarea required rows={3} minLength={5} maxLength={1500} value={form.data.result}
                    onChange={event => form.setData('result', event.target.value)} />
            </label>}
            {Object.values(form.errors).map(error => <p role="alert" key={error} className="form-error">{error}</p>)}
            <button disabled={form.processing}>{planning ? 'Simpan rencana' : 'Selesaikan pembinaan'}</button>
        </form>}
    </section>;
}

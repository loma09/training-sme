import { useEffect, useRef, useState } from 'react';
import Shell from '../Shell';
import { Coaching, date, Review } from '../Evaluation';

function Ratings({ tasks, individual = false }) {
    return <div className="team-ratings">
        {[1, 2, 3].map(month => {
            const rated = tasks.filter(task => task.month === month && task.completed && task.rating != null);
            const mean = rated.length ? rated.reduce((sum, task) => sum + Number(task.rating), 0) / rated.length : null;
            return <div key={month}>
                <span>Bulan {month}</span>
                <div className="team-track" aria-hidden="true">
                    {mean !== null && <i style={{ width: mean * 20 + '%' }} />}
                </div>
                {mean === null ? <small>Belum dinilai</small> : <span>
                    <b>{mean.toLocaleString('id-ID', { maximumFractionDigits: 1 })}/5</b>
                    {!individual && <small> · {rated.length} nilai</small>}
                </span>}
            </div>;
        })}
    </div>;
}

function TeamOverview({ assignments }) {
    const rows = assignments.filter(row => !row.archived);
    const passed = rows.filter(row => row.test === 'Lulus').length;
    const active = rows.filter(row => row.active).length;
    const late = rows.filter(row => row.active && row.deadline && row.test === 'Lewat tenggat').length;
    const groups = [
        { label: 'Lulus', count: passed, color: '#007a69' },
        { label: 'Dalam pelatihan', count: active - late, color: 'var(--blue-bright)' },
        { label: 'Lewat tenggat', count: late, color: '#cc512d' },
        { label: 'Terjadwal', count: rows.length - passed - active, color: '#9bafc8' },
    ];

    return <div className="team-overview">
        <section>
            <h2>Kelulusan training</h2>
            {rows.length ? <>
                <p><strong>{Math.round(passed / rows.length * 100)}%</strong> {passed} dari {rows.length} penugasan lulus</p>
                <div className="team-track" aria-hidden="true">
                    {groups.map(group => <i key={group.label} style={{ width: group.count / rows.length * 100 + '%', background: group.color }} />)}
                </div>
                <ul>{groups.map(group => <li key={group.label}>
                    <i aria-hidden="true" style={{ background: group.color }} />
                    {group.label} <b>{group.count}</b>
                </li>)}</ul>
            </> : <p>Belum ada penugasan di luar arsip.</p>}
        </section>
        <section>
            <h2>Rata-rata evaluasi tim</h2>
            <Ratings tasks={rows.flatMap(row => row.tasks)} />
        </section>
    </div>;
}

function EvaluationDialog({ row, task, today, dismiss }) {
    const dialog = useRef(null);
    useEffect(() => {
        const element = dialog.current;
        element.showModal();
        return () => element.close();
    }, []);

    return <dialog ref={dialog} className="team-dialog" aria-labelledby="person" onCancel={dismiss}>
        <header>
            <div><h2 id="person">{row.member}</h2><p>{row.batch}</p></div>
            <button type="button" className="secondary" onClick={dismiss}>Tutup</button>
        </header>
        {(!task || task.month > 1) && <section className="team-history">
            <h3>Riwayat evaluasi</h3>
            {row.tasks.filter(item => item.completed).map(item => <div key={item.month}>
                <strong>Bulan {item.month} · {item.rating}/5</strong> <time>{date(item.completed)}</time>
                <p>{item.observation}</p>
            </div>)}
        </section>}
        {task ? <Review task={task} onSaved={dismiss} /> :
            <Coaching coaching={row.coaching} today={today} onSaved={dismiss} />}
    </dialog>;
}

function Progress({ row }) {
    const pending = row.modules.filter(module => module.status !== 'passed');
    return <article className="team-course">
        <div>
            <h3>{row.batch}</h3>
            <p>{row.archived ? 'Diarsipkan' : row.status} · {row.test}</p>
            <p>Nilai terakhir <b>{row.latestScore ?? '—'}</b> · Minimal {row.threshold}</p>
            <p>{row.deadline ? 'Tenggat tes ' + date(row.deadline) + ' WIB' : 'Tanpa tenggat tes'}</p>
            {row.modules.length > 0 && <details>
                <summary>{pending.length ? pending.length + ' modul belum lulus' : 'Semua modul lulus'}</summary>
                {(pending.length ? pending : row.modules).map((module, index) => <p key={index}>
                    {module.name} · {module.score ?? 'Belum tes'} {module.status === 'passed' ? '(Lulus)' : module.attempts > 0 && '(Belum lulus)'}
                </p>)}
            </details>}
        </div>
        {row.tasks.length > 0 && <div>
            <h3>Evaluasi</h3>
            <Ratings tasks={row.tasks} individual />
            {row.tasks.map(task => <p key={task.month}>
                <b>Bulan {task.month}</b> · {task.completed ? date(task.completed) : task.status + ' · Tenggat ' + date(task.due)}
                {task.observation && <span>{task.observation}</span>}
            </p>)}
            {row.coaching?.completed && <details>
                <summary>Pembinaan selesai · {date(row.coaching.completed)}</summary>
                <p>Rencana · {row.coaching.plan}</p>
                <p>Target · {date(row.coaching.due)}</p>
                <p>Hasil · {row.coaching.result}</p>
            </details>}
        </div>}
    </article>;
}

export default function Team({ employees, assignments, queue, today }) {
    const [selected, setSelected] = useState(null);
    const byId = new Map(assignments.map(row => [row.id, row]));
    const byMember = new Map();
    for (const row of assignments) {
        if (!byMember.has(row.memberId)) byMember.set(row.memberId, []);
        byMember.get(row.memberId).push(row);
    }
    const coaching = assignments.filter(row => row.coaching?.href)
        .sort((a, b) => (a.coaching.due || '9999').localeCompare(b.coaching.due || '9999'));
    const current = byId.get(selected?.id);
    const review = current?.tasks.find(task => task.month === selected.month && task.href);

    return <Shell title="Tim Saya" className="workflow team-page">
        <header className="library-heading">
            <h1>Tim Saya</h1>
            <p>{employees.length} bawahan langsung</p>
        </header>
        {employees.length > 0 && <TeamOverview assignments={assignments} />}
        <section>
            <h2>Tugas penilaian ({queue.length})</h2>
            <div className="team-list">
                {!queue.length && <p>Belum ada evaluasi yang perlu diisi.</p>}
                {queue.map(({ assignmentId, month, due }) => {
                    const row = byId.get(assignmentId);
                    return <div className="team-action" key={assignmentId}>
                        <div><strong>{row.member}</strong><p>{row.batch}</p></div>
                        <div><b>Bulan {month}</b><p className={due < today ? 'team-late' : ''}>
                            {due < today ? 'Lewat tenggat ' : 'Tenggat '}{date(due)}
                        </p></div>
                        <button onClick={() => setSelected({ id: row.id, month })}>Nilai sekarang</button>
                    </div>;
                })}
            </div>
        </section>
        {coaching.length > 0 && <section>
            <h2>Tindak lanjut pembinaan ({coaching.length})</h2>
            <div className="team-list">
                {coaching.map(row => <div key={row.id} className="team-action">
                    <div><strong>{row.member}</strong><p>{row.batch}</p></div>
                    <div><b>Bulan 3 · {row.tasks.find(task => task.month === 3).rating}/5</b>
                        <p className={row.coaching.late ? 'team-late' : ''}>{row.coaching.due ?
                            (row.coaching.late ? 'Lewat target ' : 'Target ') + date(row.coaching.due) : 'Belum ada rencana'}</p>
                    </div>
                    <button className="secondary" onClick={() => setSelected({ id: row.id })}>
                        {row.coaching.plan ? 'Catat hasil' : 'Buat rencana'}
                    </button>
                </div>)}
            </div>
        </section>}
        <section>
            <h2>Progres anggota tim</h2>
            <div className="team-list">
                {!employees.length && <p>Belum ada karyawan yang ditautkan ke akun ini.</p>}
                {employees.map(employee => {
                    const rows = byMember.get(employee.id) || [];
                    const active = rows.filter(row => row.active);
                    return <details key={employee.id}>
                        <summary>
                            <div><strong>{employee.name}</strong>
                                <p>{[employee.position, employee.department].filter(Boolean).join(' · ')}</p>
                            </div>
                            <span>{active.length} training aktif</span>
                        </summary>
                        {!rows.length && <p>Belum ada penugasan training.</p>}
                        {active.map(row => <Progress key={row.id} row={row} />)}
                        {rows.filter(row => !row.active).map(row => <Progress key={row.id} row={row} />)}
                    </details>;
                })}
            </div>
        </section>
        {current && (review || current.coaching?.href) &&
            <EvaluationDialog key={current.id} row={current} task={review} today={today} dismiss={() => setSelected(null)} />}
    </Shell>;
}

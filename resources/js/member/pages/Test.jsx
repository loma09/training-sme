import { Link, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Shell, { CourseTabs } from '../Shell';

export default function Test(props) {
    return <PostTest key={props.batch.testHref + ':' + props.attemptToken} {...props} />;
}

function PostTest({ batch, moduleTitle, attempts, latest, remaining, passed, passScore, attemptLimit, questions, quizRevision, deadlinePassed, postTestDue, attemptToken, nextModule, briefing }) {
    const draftKey = attemptToken && 'training-quiz:' + attemptToken + ':' + quizRevision;
    const [draft] = useState(() => {
        try { return draftKey ? JSON.parse(sessionStorage.getItem(draftKey)) : null; }
        catch { return null; }
    });
    const form = useForm({ answers: draft?.answers ?? {} });
    const [sendError, setSendError] = useState('');
    const [step, setStep] = useState(0);
    const [review, setReview] = useState(false);
    const [retry, setRetry] = useState(Boolean(draft));
    const title = useRef(null);
    const question = questions[step];
    const answered = questions.filter(({ id }) => form.data.answers[id] !== undefined).length;
    const progressPercent = questions.length ? Math.round((answered / questions.length) * 100) : 0;
    const showingResult = latest && (!retry || passed || !remaining || deadlinePassed);

    useEffect(() => {
        if (!draftKey) return;
        try {
            if (Object.keys(form.data.answers).length) {
                sessionStorage.setItem(draftKey, JSON.stringify({ answers: form.data.answers }));
            } else {
                sessionStorage.removeItem(draftKey);
            }
        } catch {}
    }, [draftKey, form.data.answers]);

    function clearDraft() {
        try { if (draftKey) sessionStorage.removeItem(draftKey); } catch {}
    }

    function changeStep(index, showReview = false) {
        setStep(index);
        setReview(showReview);
        requestAnimationFrame(() => title.current?.focus());
    }

    function submit() {
        setSendError('');
        form.transform((data) => ({ ...data, quiz_revision: quizRevision, attempt_token: attemptToken }));
        form.post(batch.testHref, {
            onSuccess: () => { clearDraft(); form.reset('answers'); setStep(0); setReview(false); setRetry(false); },
            onNetworkError: () => {
                setSendError('Pengiriman belum bisa dikonfirmasi. Periksa koneksi, lalu klik Kirim jawaban lagi.');
                return false;
            },
            onError: (errors) => {
                if (errors.quiz_revision) {
                    clearDraft();
                    form.reset('answers');
                    changeStep(0);
                }
            },
        });
    }

    const firstError = Object.values(form.errors)[0];

    return (
        <Shell title="Post-test" className="course">
            <Link href="/member" className="crumb">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="m15 18-6-6 6-6" />
                </svg>
                Kembali ke Training Saya
            </Link>
            <header className="course-heading"><h1>{batch.title}</h1></header>
            <CourseTabs batch={batch} active="test" hasTest={!moduleTitle} />
            <div className="quiz-layout">
                <section className="quiz-paper" aria-labelledby="test-title">
                    <h2 id="test-title">{moduleTitle ? 'Post-test ' + moduleTitle : 'Post-test'}</h2>
                    {sendError && <p role="alert" className="form-error">{sendError}</p>}
                    {firstError && <p role="alert" className="form-error">{Array.isArray(firstError) ? firstError[0] : firstError}</p>}
                    {deadlinePassed && (
                        <div className="test-deadline-notice">
                            <strong>Terlambat</strong>
                            <p>Tenggat sudah lewat dan post-test ditutup. Hubungi HR jika perlu perpanjangan.</p>
                        </div>
                    )}
                    {showingResult ? (
                        <>
                            <section className={'score-card ' + (passed ? 'passed' : '')} aria-label="Hasil terakhir">
                                <div>
                                    <strong>{passed ? 'Lulus' : remaining ? 'Belum lulus' : 'Perlu tindak lanjut'}</strong>
                                    {!deadlinePassed && (
                                        <p>{passed ? 'Post-test selesai.' : briefing ? briefing.label + '. ' + (briefing.schedule || 'Hubungi SME untuk jadwal sesi.') : remaining ? 'Kamu bisa langsung mengerjakan ulang.' : 'Jatah tes ulang habis. Hubungi HR.'}</p>
                                    )}
                                </div>
                                <div className="score" aria-label={'Nilai ' + latest.score + ' dari 100'}>
                                    {latest.score}<small>/100</small>
                                </div>
                            </section>
                            {!briefing && remaining > 0 && !passed && !deadlinePassed && (
                                <button type="button" className="primary" onClick={() => setRetry(true)}>Kerjakan ulang</button>
                            )}
                            {passed && nextModule && (
                                <Link href={nextModule.href} className="primary">Lanjut ke {nextModule.title}</Link>
                            )}
                            {passed && moduleTitle && !nextModule && (
                                <Link href={batch.href} className="outline-test">Kembali ke daftar modul</Link>
                            )}
                            <details className="attempt-history">
                                <summary>
                                    Riwayat percobaan
                                    <span className="history-show" aria-hidden="true">Tampilkan</span>
                                    <span className="history-hide" aria-hidden="true">Sembunyikan</span>
                                </summary>
                                <ul>
                                    {attempts.map((attempt) => (
                                        <li key={attempt.number}>
                                            <span>Percobaan {attempt.number}</span>
                                            <strong>{attempt.score}/100</strong>
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        </>
                    ) : question ? (
                        <>
                            <div className="test-meter">
                                <div className="test-meter-head">
                                    <span>{answered} dari {questions.length} terjawab</span>
                                    <span>{progressPercent}%</span>
                                </div>
                                <div className="meter-track" role="progressbar" aria-label="Progres post-test" aria-valuenow={answered} aria-valuemin={0} aria-valuemax={questions.length}>
                                    <div className="meter-fill" style={{ width: progressPercent + '%' }} />
                                </div>
                            </div>
                            {review ? (
                                <>
                                    <h3 tabIndex="-1" ref={title}>Tinjau jawaban</h3>
                                    <ol className="review-list">
                                        {questions.map((item, index) => (
                                            <li key={item.id}>
                                                <div>
                                                    {item.prompt}
                                                    <small>{item.choices[form.data.answers[item.id]] ?? 'Belum dijawab'}</small>
                                                </div>
                                                <button type="button" onClick={() => changeStep(index)}>Ubah</button>
                                            </li>
                                        ))}
                                    </ol>
                                </>
                            ) : (
                                <>
                                    <p className="question-count">Soal {step + 1} dari {questions.length}</p>
                                    <h3 id="post-test-question" tabIndex="-1" ref={title}>{question.prompt}</h3>
                                    <fieldset className="options" aria-labelledby="post-test-question">
                                        <legend className="sr-only">Pilih satu jawaban</legend>
                                        {question.choices.map((choice, index) => (
                                            <label key={index} className="choice">
                                                <input
                                                    type="radio"
                                                    name={'question-' + question.id}
                                                    checked={form.data.answers[question.id] === index}
                                                    onChange={() => form.setData('answers', { ...form.data.answers, [question.id]: index })}
                                                />
                                                <span>{choice}</span>
                                            </label>
                                        ))}
                                    </fieldset>
                                </>
                            )}
                            <div className="quiz-actions">
                                <button
                                    type="button"
                                    className="secondary"
                                    disabled={!review && step === 0}
                                    onClick={() => changeStep(review ? step : step - 1)}
                                >
                                    Sebelumnya
                                </button>
                                {review ? (
                                    <button
                                        type="button"
                                        className="primary"
                                        onClick={submit}
                                        disabled={form.processing || answered !== questions.length}
                                    >
                                        {form.processing ? 'Mengirim…' : 'Kirim jawaban'}
                                    </button>
                                ) : step < questions.length - 1 ? (
                                    <button
                                        type="button"
                                        className="primary"
                                        onClick={() => changeStep(step + 1)}
                                        disabled={form.data.answers[question.id] === undefined}
                                    >
                                        Berikutnya
                                    </button>
                                ) : (
                                    <button
                                        type="button"
                                        className="primary"
                                        onClick={() => changeStep(step, true)}
                                        disabled={answered !== questions.length}
                                    >
                                        Tinjau jawaban
                                    </button>
                                )}
                            </div>
                        </>
                    ) : (
                        !deadlinePassed && <p className="empty">Post-test belum tersedia.</p>
                    )}
                </section>
                <aside className="quiz-side">
                    <h2>Ketentuan tes</h2>
                    <dl>
                        <div><dt>Nilai lulus</dt><dd>{passScore}/100</dd></div>
                        {postTestDue && <div><dt>Tenggat</dt><dd>{postTestDue}, 23.59 WIB</dd></div>}
                        <div><dt>Sisa percobaan</dt><dd>{remaining} dari {attemptLimit}</dd></div>
                    </dl>
                    {!showingResult && questions.length > 0 && (
                        <nav className="question-nav" aria-label="Pilih soal">
                            {questions.map((item, index) => (
                                <button
                                    type="button"
                                    key={item.id}
                                    aria-label={'Soal ' + (index + 1) + (form.data.answers[item.id] !== undefined ? ', terjawab' : '')}
                                    aria-current={!review && step === index ? 'step' : undefined}
                                    data-answered={form.data.answers[item.id] !== undefined}
                                    onClick={() => changeStep(index)}
                                >
                                    {index + 1}
                                </button>
                            ))}
                        </nav>
                    )}
                </aside>
            </div>
        </Shell>
    );
}

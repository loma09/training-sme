import { useForm } from '@inertiajs/react';
import Shell from '../Shell';

export default function CheckIn({ title, expired, location, url, attendance }) {
    const form = useForm({});
    return <Shell title="Kehadiran" className="workflow">
        <h1>Kehadiran sosialisasi</h1>
        <section className="ledger">
            {expired ? <p>QR sudah tidak berlaku. Mintalah QR aktif kepada SME.</p> : <>
                <h2>{title}</h2><p>{location}</p>
                {attendance ? <p>{attendance === 'present' ? 'Anda sudah tercatat hadir.' : 'Anda tercatat tidak hadir. Hubungi SME untuk koreksi.'}</p> :
                    <button disabled={form.processing} onClick={() => form.post(url)}>Konfirmasi kehadiran</button>}
                {form.errors.member && <p role="alert">{form.errors.member}</p>}
            </>}
        </section>
    </Shell>;
}

import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import Shell from '../Shell';

export default function PushSettings({ publicKey, endpoints }) {
    const [install, setInstall] = useState(window.trainingInstall);
    useEffect(() => {
        const ready = () => setInstall(window.trainingInstall);
        window.addEventListener('training-install-ready', ready);
        return () => window.removeEventListener('training-install-ready', ready);
    }, []);
    const [enabled, setEnabled] = useState(null);
    const [message, setMessage] = useState('');
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        if (!publicKey) {
            setMessage('Server notifikasi belum siap. Hubungi pengelola Training SME.');
            return;
        }
        if (!('PushManager' in window && 'serviceWorker' in navigator && 'Notification' in window)) {
            setMessage('Gunakan browser yang mendukung notifikasi melalui HTTPS. Di iPhone, buka portal dari Layar Utama.');
            return;
        }
        navigator.serviceWorker.ready.then(async registration => {
            const sub = await registration.pushManager.getSubscription();
            if (!sub) return setEnabled(false);
            const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(sub.endpoint));
            setEnabled(endpoints.includes(Array.from(new Uint8Array(digest), b => b.toString(16).padStart(2, '0')).join('')));
        }).catch(() => setMessage('Status notifikasi belum bisa dibaca. Muat ulang halaman.'));
    }, [endpoints, publicKey]);

    async function toggle() {
        setBusy(true);
        setMessage('');
        try {
            if (!enabled && await Notification.requestPermission() !== 'granted') {
                setMessage('Izinkan notifikasi di pengaturan browser terlebih dahulu.');
                setBusy(false);
                return;
            }
            const { pushManager } = await navigator.serviceWorker.ready;
            let sub = await pushManager.getSubscription();
            if (!enabled && !sub) sub = await pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: publicKey });
            if (!sub) { setEnabled(false); setBusy(false); return; }
            router.post('/member/notifikasi', { ...sub.toJSON(), enabled: !enabled }, {
                onSuccess: () => { if (enabled) sub.unsubscribe().catch(() => {}); setEnabled(!enabled); },
                onError: errors => setMessage(errors.throttle || 'Perangkat tidak bisa didaftarkan. Periksa izin browser.'),
                onFinish: () => setBusy(false),
            });
        } catch {
            setMessage('Notifikasi gagal diubah. Periksa koneksi dan izin browser.');
            setBusy(false);
        }
    }
    return <Shell title="Notifikasi" className="workflow">
        <h1>Notifikasi perangkat</h1>
        {install && <button onClick={async () => {
            await install.prompt();
            setInstall(null);
            window.trainingInstall = null;
        }}>Pasang Training SME</button>}
        <section className="ledger">
            <h2>{enabled === null ? 'Memeriksa dukungan browser' : enabled ? 'Notifikasi aktif' : 'Notifikasi nonaktif'}</h2>
            <p>Dapatkan kabar tentang training baru, materi yang siap dipelajari, jadwal sosialisasi, tenggat post-test, dan evaluasi. Aktifkan hanya di perangkat pribadi.</p>
            {enabled !== null && <button disabled={busy} onClick={toggle}>{enabled ? 'Nonaktifkan notifikasi' : 'Aktifkan notifikasi'}</button>}
            <p role="status">{message}</p>
        </section>
    </Shell>;
}

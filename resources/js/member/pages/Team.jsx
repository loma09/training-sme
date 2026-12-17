import Shell from '../Shell';

export default function Team({ employees }) {
    return (
        <Shell title="Tim Saya" home="/member/tim" homeLabel="Tim Saya">
            <header className="library-heading">
                <h1>Tim Saya</h1>
                <p>{employees.length} bawahan langsung</p>
            </header>
            {employees.length ? (
                <ul className="training-list team-directory">
                    {employees.map((employee) => (
                        <li key={employee.id}>
                            <strong>{employee.name}</strong>
                            <span>{[employee.position, employee.department].filter(Boolean).join(' · ')}</span>
                        </li>
                    ))}
                </ul>
            ) : <p>Belum ada karyawan yang ditautkan ke akun ini.</p>}
        </Shell>
    );
}

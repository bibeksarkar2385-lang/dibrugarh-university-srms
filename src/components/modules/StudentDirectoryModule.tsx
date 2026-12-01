import React, { useEffect, useMemo, useState } from 'react';
import { Eye, Filter, Search, ShieldCheck, UserRound, X } from 'lucide-react';
import { fetchStudents } from '../../services/apiBridge';
import type { Student } from '../../types/srms';

type AccountFilter = 'ALL' | 'ACTIVE' | 'INACTIVE' | 'NONE';

const cardClass = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm';

function accountLabel(student: Student): string {
  if (student.account_is_active === null || student.account_is_active === undefined) return 'No account';
  return student.account_is_active ? 'Active' : 'Inactive';
}

export const StudentDirectoryModule: React.FC = () => {
  const [students, setStudents] = useState<Student[]>([]);
  const [searchTerm, setSearchTerm] = useState('');
  const [hostelFilter, setHostelFilter] = useState('ALL');
  const [departmentFilter, setDepartmentFilter] = useState('ALL');
  const [programFilter, setProgramFilter] = useState('ALL');
  const [sessionFilter, setSessionFilter] = useState('ALL');
  const [accountFilter, setAccountFilter] = useState<AccountFilter>('ALL');
  const [selectedStudent, setSelectedStudent] = useState<Student | null>(null);
  const [loading, setLoading] = useState(true);
  const [errorMessage, setErrorMessage] = useState('');

  useEffect(() => {
    let active = true;
    setLoading(true);
    setErrorMessage('');
    fetchStudents()
      .then((records) => {
        if (active) setStudents(records);
      })
      .catch((error: unknown) => {
        if (active) {
          setStudents([]);
          setErrorMessage(error instanceof Error ? error.message : 'Unable to load student records.');
        }
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, []);

  const options = useMemo(() => ({
    hostels: [...new Map(students.filter((student) => student.hostel_id != null).map((student) => [
      String(student.hostel_id),
      student.hostel_name ?? 'Assigned hostel',
    ])).entries()],
    departments: [...new Set(students.map((student) => student.department_name).filter(Boolean))].sort(),
    programs: [...new Set(students.map((student) => student.program_name).filter(Boolean))].sort(),
    sessions: [...new Set(students.map((student) => student.academic_session).filter((value): value is string => Boolean(value)))].sort(),
  }), [students]);

  const filtered = students.filter((student) => {
    const name = `${student.first_name} ${student.middle_name ?? ''} ${student.last_name}`.toLowerCase();
    const query = searchTerm.trim().toLowerCase();
    const matchesSearch = !query
      || name.includes(query)
      || student.registration_no.toLowerCase().includes(query);
    const matchesHostel = hostelFilter === 'ALL' || String(student.hostel_id ?? '') === hostelFilter;
    const matchesDepartment = departmentFilter === 'ALL' || student.department_name === departmentFilter;
    const matchesProgram = programFilter === 'ALL' || student.program_name === programFilter;
    const matchesSession = sessionFilter === 'ALL' || student.academic_session === sessionFilter;
    const accountStatus = student.account_is_active == null
      ? 'NONE'
      : student.account_is_active ? 'ACTIVE' : 'INACTIVE';
    const matchesAccount = accountFilter === 'ALL' || accountStatus === accountFilter;
    return matchesSearch && matchesHostel && matchesDepartment && matchesProgram && matchesSession && matchesAccount;
  });

  const summary = [
    { label: 'Verified students', value: students.filter((student) => student.profile_verified).length, icon: ShieldCheck, tone: 'blue' },
    { label: 'Active hostel boarders', value: students.filter((student) => student.residential_status === 'HOSTELLER' && student.student_status === 'ACTIVE').length, icon: UserRound, tone: 'green' },
    { label: 'Pending verification', value: students.filter((student) => !student.profile_verified).length, icon: ShieldCheck, tone: 'amber' },
    { label: 'Active accounts', value: students.filter((student) => student.account_is_active === true).length, icon: UserRound, tone: 'green' },
    { label: 'Inactive accounts', value: students.filter((student) => student.account_is_active === false).length, icon: UserRound, tone: 'rose' },
    { label: 'Without allocation', value: students.filter((student) => student.residential_status !== 'HOSTELLER').length, icon: UserRound, tone: 'slate' },
  ];
  const toneClass: Record<string, string> = {
    blue: 'bg-blue-50 text-blue-700',
    green: 'bg-emerald-50 text-emerald-700',
    amber: 'bg-amber-50 text-amber-700',
    rose: 'bg-rose-50 text-rose-700',
    slate: 'bg-slate-100 text-slate-700',
  };

  return (
    <section className="space-y-6">
      <header>
        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-blue-700">Student information management</p>
        <h2 className="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">Student Management</h2>
        <p className="mt-1 text-sm text-slate-500">Manage student records and hostel-boarder eligibility.</p>
      </header>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {summary.map((item) => {
          const Icon = item.icon;
          return (
            <article key={item.label} className={cardClass}>
              <div className="flex items-start justify-between gap-3">
                <p className="text-sm font-medium text-slate-500">{item.label}</p>
                <span className={`rounded-xl p-2 ${toneClass[item.tone]}`}><Icon className="h-4 w-4" /></span>
              </div>
              <p className="mt-4 text-3xl font-bold tracking-tight text-slate-950 tabular-nums">
                {new Intl.NumberFormat('en-IN').format(item.value)}
              </p>
            </article>
          );
        })}
      </div>

      {errorMessage && (
        <div role="alert" className="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
          <p className="font-semibold">Student records are unavailable</p>
          <p className="mt-1">{errorMessage}</p>
        </div>
      )}

      <article className={cardClass}>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
          <label className="relative sm:col-span-2 xl:col-span-1">
            <span className="sr-only">Search students</span>
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              type="search"
              placeholder="Search name or registration number"
              value={searchTerm}
              onChange={(event) => setSearchTerm(event.target.value)}
              className="w-full rounded-xl border border-slate-200 bg-slate-50 py-2.5 pl-9 pr-3 text-sm text-slate-800 outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-100"
            />
          </label>
          <label className="flex items-center gap-2">
            <Filter className="h-4 w-4 shrink-0 text-slate-400" />
            <span className="sr-only">Filter by hostel</span>
            <select value={hostelFilter} onChange={(event) => setHostelFilter(event.target.value)} className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700">
              <option value="ALL">All hostels</option>
              {options.hostels.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
            </select>
          </label>
          <label>
            <span className="sr-only">Filter by department</span>
            <select value={departmentFilter} onChange={(event) => setDepartmentFilter(event.target.value)} className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700">
              <option value="ALL">All departments</option>
              {options.departments.map((department) => <option key={department}>{department}</option>)}
            </select>
          </label>
          <label>
            <span className="sr-only">Filter by programme</span>
            <select value={programFilter} onChange={(event) => setProgramFilter(event.target.value)} className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700">
              <option value="ALL">All programmes</option>
              {options.programs.map((program) => <option key={program}>{program}</option>)}
            </select>
          </label>
          <label>
            <span className="sr-only">Filter by academic session</span>
            <select value={sessionFilter} onChange={(event) => setSessionFilter(event.target.value)} className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700">
              <option value="ALL">All academic sessions</option>
              {options.sessions.map((session) => <option key={session}>{session}</option>)}
            </select>
          </label>
          <label>
            <span className="sr-only">Filter by account status</span>
            <select value={accountFilter} onChange={(event) => setAccountFilter(event.target.value as AccountFilter)} className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700">
              <option value="ALL">All account statuses</option>
              <option value="ACTIVE">Active account</option>
              <option value="INACTIVE">Inactive account</option>
              <option value="NONE">No account</option>
            </select>
          </label>
        </div>
      </article>

      <article className={`${cardClass} overflow-hidden p-0`}>
        <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
          <div>
            <h3 className="text-base font-semibold text-slate-900">Student directory</h3>
            <p className="mt-1 text-xs text-slate-500">{filtered.length} matching records</p>
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[980px] text-left text-xs">
            <thead>
              <tr className="border-b border-slate-100 bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500">
                <th className="px-5 py-3 font-semibold">Student ID</th>
                <th className="px-4 py-3 font-semibold">Registration number</th>
                <th className="px-4 py-3 font-semibold">Student</th>
                <th className="px-4 py-3 font-semibold">Department / programme</th>
                <th className="px-4 py-3 font-semibold">Session</th>
                <th className="px-4 py-3 font-semibold">Hostel / room</th>
                <th className="px-4 py-3 font-semibold">Email</th>
                <th className="px-4 py-3 font-semibold">Account</th>
                <th className="px-5 py-3 text-right font-semibold">Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filtered.map((student) => (
                <tr key={student.student_id} className="transition hover:bg-slate-50">
                  <td className="px-5 py-3 font-mono text-slate-500">{student.student_id}</td>
                  <td className="px-4 py-3 font-mono font-medium text-slate-700">{student.registration_no}</td>
                  <td className="px-4 py-3">
                    <p className="font-semibold text-slate-900">{student.first_name} {student.middle_name} {student.last_name}</p>
                    <p className="mt-0.5 text-[10px] text-slate-500">{student.student_status}</p>
                  </td>
                  <td className="px-4 py-3">
                    <p className="font-medium text-slate-700">{student.department_name}</p>
                    <p className="mt-0.5 text-[10px] text-slate-500">{student.program_name}</p>
                  </td>
                  <td className="px-4 py-3 text-slate-600">{student.academic_session ?? 'Not recorded'}</td>
                  <td className="px-4 py-3 text-slate-600">
                    {student.residential_status === 'HOSTELLER'
                      ? <>{student.hostel_name}<span className="block text-[10px] text-slate-500">Room {student.room_number ?? '—'}</span></>
                      : 'No allocation'}
                  </td>
                  <td className="px-4 py-3 text-slate-600">{student.email ?? '—'}</td>
                  <td className="px-4 py-3">
                    <span className={`rounded-full px-2 py-1 text-[10px] font-semibold ${
                      student.account_is_active === true
                        ? 'bg-emerald-50 text-emerald-700'
                        : student.account_is_active === false
                          ? 'bg-rose-50 text-rose-700'
                          : 'bg-slate-100 text-slate-600'
                    }`}>
                      {accountLabel(student)}
                    </span>
                  </td>
                  <td className="px-5 py-3 text-right">
                    <button type="button" onClick={() => setSelectedStudent(student)} className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1.5 font-semibold text-blue-700 transition hover:border-blue-200 hover:bg-blue-50">
                      <Eye className="h-3.5 w-3.5" /> Profile
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {!loading && filtered.length === 0 && !errorMessage && (
            <p className="px-5 py-10 text-center text-sm text-slate-500">No student records match these filters.</p>
          )}
          {loading && <p className="px-5 py-10 text-center text-sm text-slate-500">Loading student records…</p>}
        </div>
      </article>

      {selectedStudent && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4" onMouseDown={(event) => {
          if (event.target === event.currentTarget) setSelectedStudent(null);
        }}>
          <section role="dialog" aria-modal="true" aria-labelledby="student-profile-title" className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl">
            <div className="flex items-start justify-between gap-4 border-b border-slate-100 pb-4">
              <div>
                <p className="text-xs font-semibold uppercase tracking-wide text-blue-700">Student profile</p>
                <h3 id="student-profile-title" className="mt-1 text-lg font-bold text-slate-900">
                  {selectedStudent.first_name} {selectedStudent.middle_name} {selectedStudent.last_name}
                </h3>
                <p className="mt-1 font-mono text-xs text-slate-500">{selectedStudent.registration_no}</p>
              </div>
              <button type="button" onClick={() => setSelectedStudent(null)} aria-label="Close student profile" className="rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700">
                <X className="h-4 w-4" />
              </button>
            </div>
            <div className="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
              {[
                ['Personal information', `${selectedStudent.gender ?? 'Not recorded'} · ${selectedStudent.date_of_birth ?? 'DOB not recorded'} · ${selectedStudent.phone ?? 'Phone not recorded'}`],
                ['Academic information', `${selectedStudent.program_name} · ${selectedStudent.department_name} · ${selectedStudent.academic_session ?? 'Session not recorded'}`],
                ['Hostel information', selectedStudent.residential_status === 'HOSTELLER'
                  ? `${selectedStudent.hostel_name} · Room ${selectedStudent.room_number ?? 'Not recorded'}`
                  : 'No active room allocation'],
                ['Academic record', `CGPA ${selectedStudent.cgpa ?? 'Not recorded'} · SGPA ${selectedStudent.sgpa ?? 'Not recorded'}`],
                ['Profile verification', selectedStudent.profile_verified ? 'Verified' : 'Pending verification'],
                ['Account lifecycle', accountLabel(selectedStudent)],
              ].map(([label, value]) => (
                <div key={label} className="rounded-xl border border-slate-100 bg-slate-50 p-4">
                  <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{label}</p>
                  <p className="mt-2 text-sm leading-relaxed text-slate-800">{value}</p>
                </div>
              ))}
              <div className="rounded-xl border border-slate-100 bg-slate-50 p-4 sm:col-span-2">
                <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Registered email</p>
                <p className="mt-2 break-all text-sm text-slate-800">{selectedStudent.email ?? 'Not recorded'}</p>
              </div>
            </div>
          </section>
        </div>
      )}
    </section>
  );
};

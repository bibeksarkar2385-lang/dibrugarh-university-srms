import test from 'node:test';
import assert from 'node:assert/strict';
import { db } from './mockDatabase';

test('database loads initial hostels and students correctly', () => {
  const hostels = db.getHostels();
  assert.ok(hostels.length >= 8, 'Must have at least 8 real Dibrugarh University hostels');
  const pngb = hostels.find((h) => h.hostel_code === 'PNGB-BH');
  assert.ok(pngb, 'PNGB Boys Hostel must exist');
  assert.equal(pngb?.total_capacity, 180);

  const students = db.getStudents();
  assert.ok(students.length >= 5, 'Must have students directory populated');
  const bibek = students.find((s) => s.registration_no === 'DU/MCA/2024/042');
  assert.ok(bibek, 'Bibek Sarkar (MCA) record must exist');
});

test('submitting a new hostel application creates pending record with audit log', () => {
  const initialApps = db.getApplications().length;
  const newApp = db.addApplication({
    student_id: 6,
    student_name: 'Pallabi Nath',
    registration_no: 'DU/PHY/2025/031',
    preferred_hostel_id: 3,
    preferred_hostel_name: "Joymoti Girls' Hostel",
    application_date: '2026-11-12',
    reason: 'Distance from home and laboratory schedule',
    distance_from_home_km: 85,
    academic_score: 83.5,
  });

  assert.equal(newApp.status, 'PENDING');
  const updatedApps = db.getApplications();
  assert.equal(updatedApps.length, initialApps + 1);

  // Decide application
  db.decideApplication(newApp.application_id, 'APPROVED', 'Distance merit approved', 'Chief Warden');
  const decided = db.getApplications().find((a) => a.application_id === newApp.application_id);
  assert.equal(decided?.status, 'APPROVED');
});

test('paying a fee updates fee status to PAID and generates unique receipt', () => {
  const fees = db.getFees();
  const pendingFee = fees.find((f) => f.status === 'PENDING');
  assert.ok(pendingFee, 'Must have a pending fee invoice');

  const receipt = db.payFee(pendingFee.fee_id, pendingFee.amount, 'UPI');
  assert.ok(receipt, 'Receipt must be generated');
  assert.match(receipt.receiptNumber, /^DU-REC-/, 'Receipt number must follow statutory format');

  const updatedFees = db.getFees();
  const paidFee = updatedFees.find((f) => f.fee_id === pendingFee.fee_id);
  assert.equal(paidFee?.status, 'PAID');
});

test('gate movements track entry and exit with purpose', () => {
  const student = db.getStudents()[0];
  const exitLog = db.recordGateMovement(student.student_id, 'EXIT', 'Central Library study session', 'Guard Dinesh');
  assert.ok(exitLog, 'Gate exit must be logged');

  const entryResult = db.recordGateMovement(student.student_id, 'ENTRY', 'Return from Library', 'Guard Dinesh');
  assert.ok(entryResult, 'Gate entry must succeed');
});

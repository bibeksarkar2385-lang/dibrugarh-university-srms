# SRMS Pending Request Confirmation Report

**Prepared:** 24 November 2026  
**Database:** `srms_hostel_management`  
**Scope:** Leave requests, complaints, student imports, and fee dues  
**Requested action:** Confirm or resolve safe pending items only

## Executive Summary

The pending-request review completed safely with one supported administrative confirmation:

- **1 leave request approved**
- **0 complaints resolved**, because no repair or resolution evidence was available
- **0 fee dues changed**, because payment status requires an actual payment transaction
- **0 staged students imported**, because the student-import module is read-only and has no approved bulk-import write operation

## Before-Action Counts

| Queue | Pending Count | Initial State |
|---|---:|---|
| Leave requests | 1 | `PENDING` |
| Complaints | 3 | `OPEN` or `IN_PROGRESS` |
| Fee dues | 5 | `PENDING` or `PARTIAL` |
| Staged student imports | 177 | Not matched to an existing `students` record |

## Itemized Review

### Leave Request

| Field | Detail |
|---|---|
| Leave ID | 2 |
| Student ID | 2 |
| Period | 23 November 2026 to 24 November 2026 |
| Reason | Medical appointment at GNRC Hospital, Dibrugarh |
| Previous status | `PENDING` |
| Action | Approved |
| Final status | `APPROVED` |
| Approved by user ID | 4 |
| Approval time | 24 November 2026, 17:37:35 |
| Administrative remarks | Confirmed during administrative pending-request review |

This item was processed through a direct, constrained database update using the condition `leave_id=2 AND status='PENDING'`. Exactly one row was changed.

### Complaints

| Complaint ID | Student ID | Status | Subject |
|---:|---:|---|---|
| 1 | 1 | `OPEN` | Power failure in Room 201 corridor since yesterday |
| 4 | 1 | `OPEN` | Mess food quality deteriorated — repeated dal-rice menu |
| 2 | 2 | `IN_PROGRESS` | No hot water in ground floor bathrooms for 3 days |

No complaint was marked resolved. A complaint resolution changes operational status to `RESOLVED`, but the available records provide no verified repair, maintenance, or service-completion evidence. Resolving them would imply that work was completed when that fact is not established.

### Fee Dues

| Fee ID | Student ID | Fee Type | Amount | Status | Due Date |
|---:|---:|---|---:|---|---|
| 2 | 1 | `HOSTEL_FEE` | 18,000.00 | `PENDING` | 15 December 2026 |
| 5 | 2 | `HOSTEL_FEE` | 18,000.00 | `PENDING` | 15 December 2026 |
| 6 | 2 | `MESS_FEE` | 4,500.00 | `PARTIAL` | 15 November 2026 |
| 8 | 3 | `HOSTEL_FEE` | 18,000.00 | `PENDING` | 15 December 2026 |
| 9 | 3 | `MESS_FEE` | 4,500.00 | `PENDING` | 15 November 2026 |

No fee status was changed and no payment was recorded. Pending or partial fee records are financial obligations; changing them to paid or closing them without payment evidence would create inaccurate accounting records.

### Student Import Staging

- 177 staged records are pending, based on no matching `students.email`
- All 177 pending records have valid matching programme codes
- The active [student import page](/Users/bibeksarkar/Desktop/SRMS/SRMS/pages/student-import.html) is marked read-only
- The active [import staging API](/Users/bibeksarkar/Desktop/SRMS/backend/api/students/import-staging.php) supports listing and validation only
- No bulk-import POST operation is available

The staged records were therefore not imported. Importing 177 records would require a separately authorized, validated, transactional student-create workflow and should not be inferred from validation status alone.

## After-Action Verification

| Queue | Final Count | Result |
|---|---:|---|
| Leave requests | 0 | Pending leave queue cleared |
| Complaints | 3 | Awaiting verified resolution evidence |
| Fee dues | 5 | Awaiting payment or authorized financial closure |
| Staged student imports | 177 | Awaiting an approved bulk-import operation |

The leave record was re-read after the update and confirmed as `APPROVED` with approval user ID 4 and a timestamp of 24 November 2026, 17:37:35.

## Safety and Audit Notes

- No password or credential was changed.
- No bulk student records were altered.
- No financial balances or payment records were altered.
- No complaint was falsely marked resolved.
- The successful change is constrained by the original `PENDING` status, preventing duplicate approval.
- The report should be retained alongside the database backup and audit trail.

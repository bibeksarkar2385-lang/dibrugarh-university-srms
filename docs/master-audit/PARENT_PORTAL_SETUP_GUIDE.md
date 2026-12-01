# Parent Portal Setup Guide

## How the Parent receives access

The current app does not send email. After a successful HOD admission, the authenticated HOD result displays the Parent Login ID and a one-time setup link. The HOD provides that link to the named parent through the university's approved channel. The setup token is in the URL fragment and is not stored in plaintext in MySQL or included in the VC dashboard response.

The user account starts inactive. The Parent should create the password after the Warden verifies the admission. If a password is set earlier, sign-in remains disabled until the Warden activates the verified admission.

## Parent setup steps

1. Obtain the one-time link and Parent Login ID from the HOD who completed the admission.
2. Open the link in a browser served by the local SRMS router, for example `http://127.0.0.1:8000/parent-setup.html` with the supplied fragment.
3. Enter and confirm a password with at least 12 characters. There is no default Parent password.
4. After the assigned Warden verifies all documents and the actual allocation, open `http://127.0.0.1:8000/login.html?type=parent`.
5. Sign in with the Parent Login ID and the password just created.
6. Confirm that only linked eligible student records appear. Parent dashboard queries derive the Parent profile from the authenticated session and do not accept a caller-supplied student ID to widen access.

## Security and lifecycle details

- The HOD creates a random 256-bit setup token. MySQL stores only its SHA-256 hash.
- A setup link expires after 48 hours and can be used once. The endpoint rejects missing, invalid, expired, or previously used links.
- The selected password is stored as a password hash. The temporary random password used during account creation is not provided to the Parent and is cleared from memory after hashing.
- Warden verification activates the linked Parent only after the document checks and actual allocation checks pass.
- A Parent can have multiple student relationships; dashboard results are scoped through those relationships and admissions must be confirmed (or belong to a legacy student without an admission record).
- The link is displayed in the HOD success result and is not emailed automatically. Do not paste setup links or tokens into public tickets, screenshots, or chat.

## Current database note

The latest read-only audit found one inactive Parent account linked to a provisional admission and one unused, unexpired setup-token hash. The token was not read, exposed, consumed, or replaced. The corresponding record may be the result of the earlier Safari submission; confirm the student's identity privately before any further registration or Parent action.

Parent password creation and sign-in were not tested in this audit because the available database is live and no disposable database was available. Do not use the current Parent token as a test fixture.

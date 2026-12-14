# Task: Patient Demography Modification

Source: `plan.md` §2.9, `brief.md` §3.13, built 2026-12-14. The previous task (Post Order Referral Change, done) is in git history (`git show fce299c:modules/Shared/task.md`). **All done 2026-12-14.**

## Rules

| Topic | Rule |
|---|---|
| List | Billing > Patient Demography (`/billing/patient-demography`): every branch's patients, newest first. **Patient no** (exact, focused on page load) and **Name, phone or address** (partial) filters, each applied on Enter or when the field is left, kept in the URL. |
| Edit | Each row's three-dot menu has Edit (shown with `sh.patient.update`): a dialog with the patient's title, name, address, age / date of birth, gender, marital status, blood group, phone and national ID. The **patient no is read-only** and never saved. |
| Age | The date of birth wins and the age is derived from it; otherwise the date of birth is back-calculated from the age (`PatientAge`, shared with registration). Age shows as `age_label`. |
| Bills | Only the patient record changes; bills store the patient id, so a later print of an earlier bill shows the corrected details (no snapshot, [confirm]). |
| History | One audit entry (`patient.updated`) with the old and new values of the changed fields; a save that changes nothing writes none. |
| Access | `sh.patient.update` (Cash in-charge template, with `sh.patient.view` for the list). |

## Tasks

- [x] 1. `PatientAge` (moved out of `RegisterPatient`), `UpdatePatient`, `PUT patients/{id}`; `ListPatients` search covers the address; `AuditAction::PatientUpdated`; permission and template.
- [x] 2. `PatientDemographyTest`: update with read-only patient no and audit of changed fields, no-op; age ↔ date of birth; list filters; permission.
- [x] 3. `/billing/patient-demography`: `PatientTable` (filters, row menu), `PatientEditDialog`; `ScanFilter` takes `autoFocus`.

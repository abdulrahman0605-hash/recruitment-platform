# Recruitment & Applicant Tracking System (ATS) — WordPress Prototype

A custom WordPress recruitment platform split into a workflow/data plugin (**`ats-core`**) and a responsive public/applicant theme (**`ats-theme`**), designed so recruitment data, permissions, and state transitions survive theme changes.

## Repository Structure

```text
hiring-site/
├── plugin/
│   └── ats-core/
│       ├── ats-core.php
│       └── scripts/
│           └── seed-ats.php
└── theme/
    └── ats-theme/
        ├── archive-ats_job.php
        ├── single-ats_job.php
        ├── page-applicant-portal.php
        ├── page-register.php
        ├── page-sign-in.php
        ├── page.php
        ├── index.php
        ├── header.php
        ├── footer.php
        ├── functions.php
        └── style.css
```

> Note: WordPress core, secrets, `.env`, uploads/CVs, database dumps, temporary test helpers (`local-mailpit.php`), and local fixture files (`plugin/ats-core/tests/sample-cv.pdf`) are excluded from version control.

## Prerequisites

- PHP 8.x with WordPress (local environment such as LocalWP / Laragon / XAMPP / Docker)
- MySQL / MariaDB
- WP-CLI (recommended for seeding and resets)
- Local SMTP/test inbox such as **Mailpit** (optional, for capturing outgoing emails)

## Local Setup & Reset

1. **Clone & checkout the PR branch**
   ```bash
   git clone <your-private-repo-url>
   cd hiring-site
   git checkout feature/recruitment-platform
   ```
2. **Environment template**
   Copy `.env.example` to `.env` (or configure your local WordPress `wp-config.php`) using dummy/local values only.
3. **Install plugin & theme**
   - Link or copy `plugin/ats-core` into `wp-content/plugins/ats-core` and activate it.
   - Link or copy `theme/ats-theme` into `wp-content/themes/ats-theme` and activate it.
   - Ensure the site time zone is configured in **Settings -> General**.
4. **Reset / re-seed**
   - Reset your local test DB/install as needed, re-activate `ats-core` and `ats-theme`, and run the seed script again (see below).

## Test Users & Seed Data

Run the seed script to populate fictional test records:

```bash
wp eval-file plugin/ats-core/scripts/seed-ats.php
```

Target test fixture coverage (fictional accounts and sample PDFs only):
- **Jobs:** Two open jobs with different dynamic questions, plus one closed job.
- **Users:** Two HR managers (able to run hiring workflows without Administrator access) and two applicants.

## Test Inbox (Mailpit)

1. Start Mailpit locally and point local mail delivery (`wp_mail` / SMTP) to Mailpit during testing.
2. Open the Mailpit web UI (typically `http://localhost:8025`) to inspect confirmation, stage-change, interview, and cancellation/rejection messages.
3. Stop Mailpit and remove any temporary `mu-plugin` before committing.

## Data Model & Key Decisions

- **Plugin vs. Theme separation:** `ats-core` owns custom job metadata, dynamic question definitions, per-application answer snapshots, custom SQL tables (accessed via prepared queries), capability/ownership checks, private CV storage, concurrency control, and emails. `ats-theme` handles public job browsing, filtering, authentication, and the mobile-friendly applicant portal.
- **Question snapshots:** Submissions store the question text and answers at application time so later form edits do not rewrite historical applications.
- **Workflow & concurrency:** Stages follow `Applied -> Shortlisted -> Interview -> Hired` (no stage skipping), with `Rejected` allowed from active stages and `Hired`/`Rejected` treated as final. Updates verify nonces, capabilities, and optimistic version/state checks, returning `409 Conflict` on stale updates.
- **CV privacy:** Uploaded files are validated for actual PDF type and size (up to 5 MB) and stored outside direct public access; downloads require authorization checks.

## Test Checklist (Manual / Verification)

| Scenario | Expected Result |
| :--- | :--- |
| Complete hire | `Applied -> Shortlisted -> Interview -> Hired` persists without reload; emails sent on valid transitions |
| Rejection | Active application moves to `Rejected`; final state locked; notification sent |
| Duplicate submission | Second submission by same account for same job is blocked (including double-click) |
| Closed vacancy | Closed jobs or passed deadlines (in site time zone) reject applications |
| Invalid file | Non-PDF or > 5 MB file shows field error, preserves valid text, sends no email |
| Cross-applicant CV URL | Copied CV URL is denied to other applicants/visitors |
| Stale board update (`409`) | Two reviewers on same card: winner succeeds; loser gets `409 Conflict`; history/inbox keep only winner |
| Interview conflict | Past start times or overlapping interviewer slots are rejected; no email sent |

## Known Limitations

- Automated unit/integration test suites are not yet wired into CI in this prototype; verification above is documented from local runs.
- Local `.env.example` and WP-CLI invocation details should be matched to the reviewer's local stack if different from the default setup.

## AI Assistance

- AI assistance was used for drafting parts of the code, reviewing edge cases, security/privacy checks, and documentation; all integration, local testing, and final decisions were completed and verified manually.

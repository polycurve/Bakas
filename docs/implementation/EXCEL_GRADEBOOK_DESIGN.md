# BAKAS — Batch C: Excel Gradebook Design Proposal

**Status:** APPROVED for phased implementation (Phase C-1 in progress; C-2/C-3/C-4 pending separate go). Decisions D1–D11 all accepted with recommended options (recorded in Section 9).  
**Baseline:** `main @ 693264c` (`430` tests / `6,895` assertions, `93.21%` line coverage `4738/5083`, CI run `53278176385`).  
**Constraints:** No code, schema, dependency, or branch changes made in Phase 1. Synthetic data only. Human-interaction hold unchanged.

---

## Executive Summary

Today, BAKAS supports **one numeric score per weighted formula component** (for example, one `QUIZZES` cell out of `100`, one `OUTPUTS` cell out of `100`, one `EXAMS` cell out of `100`) stored in `grade_entries.component_scores_json` and verified in T-SQL inside `dbo.usp_SubmitGradeSheet`. There is no multi-item scoring, no attendance recording, no CSV/XLSX import or export, and no bulk roster/account provisioning.

This proposal extends BAKAS into a spreadsheet-class academic gradebook **without** sacrificing its core security invariants:

- **Native HTML/JS grid** (zero third-party spreadsheet embeds, zero user-supplied Excel formulas, strict CSP compliance).
- **Backward-compatible `WEIGHTED_COMPONENTS_V2` schema** preserving existing v1 formulas, sealed ledger events, and T-SQL recomputation fail-closed checks.
- **Zero auto-mutation of sealed grades** from attendance flags or import files.
- **Strict separation of duties** between Instructors (scores only), Registrars (rosters), and Administrators (account creation).
- **Minimal schema footprint:** Option A stays within the existing **18 tables**; Option B adds **1–2 tables** only if session-level attendance or persisted import batches are required.

---

## 0. Current Baseline Facts (verified at `main @ 693264c`)

- **Database:** SQL Server (`bakas` dev, `bakas_test` test): **18 tables**, **28 procedures**, **27 `EXECUTE` grants + 1 sequence `UPDATE` grant (`dbo.seq_grade_slip_id`)**, **30 migrations**.
  - Tables: `academic_departments`, `academic_terms`, `audit_logs`, `class_sections`, `enrollments`, `grade_change_approvals`, `grade_change_requests`, `grade_concern_tickets`, `grade_entries`, `grade_formula_versions`, `grade_ledger`, `grade_slips`, `ledger_head`, `migrations`, `passkeys`, `password_reset_tokens`, `subjects`, `users`.
- **Formula engine:** `App\Support\Grades\FormulaEngine` (`WEIGHTED_COMPONENTS`, `DECIMAL_FIXED_SCALE_8`, internal scale `16`, `Brick\Math\BigDecimal`, `RoundingMode::HalfUp`). Definition canonicalized via `CanonicalJson::encode()` and hashed in UTF-16LE SHA-256 to match SQL Server `HASHBYTES('SHA2_256', CAST(@definition_json AS VARBINARY(MAX)))`.
- **Grade conversion:** `App\Support\Grades\GradeConverter` (`SEAIT-T7-2-HALFUP-V1`, Table 7-2, `1.0`–`3.0` passing at `>=75.0%`, below `75.0%` → `5.0`, no `4.0`). Rounding to 1 decimal remains a documented assumption pending Registrar confirmation (`SEAIT_DECISION_BRIEF.md` Item 2).
- **Grade submission & ledger:** `GradeSubmissionService::submit()` locks `ledger_head` (`UPDLOCK, HOLDLOCK`), builds canonical `GRADE_SUBMITTED` envelopes, computes `entry_hash` (HMAC-SHA-256) and `grade_content_hash` (SHA-256 over canonical payload), and calls `dbo.usp_SubmitGradeSheet`, which recomputes every `NUMERIC` entry inside T-SQL and throws `51351` on mismatch. `LedgerVerifier::reconcileCurrentGrades()` verifies `component_scores`, `formula_version_id`, and `grade_content_hash` against the latest ledger event.
- **Correction workflow:** `GradeChangeRequestController` computes proposed grades from the entry's own `formula_version_id`, stores `proposed_component_scores_json`, requires evidence (uploaded files go through `EvidenceScanner` / `EvidenceScanState` fail-closed quarantine), enforces §7.3.5 cutoff (`<= deadline + 14 days`) and §7.3.5(1) downgrade block (`THROW 51319`). `ChangeApplicationController` requires action-bound passkey step-up and atomically writes `GRADE_CHANGE_APPLIED` (+ `SLIP_SUPERSEDED` if a `VALID` slip exists).
- **Account provisioning:** `dbo.usp_ProvisionUser` hard-requires `@actor_role = 'ADMINISTRATOR'` (`THROW 51201`), forces `must_change_password = 1`, generates a unique `person_key`, and forbids `ADMINISTRATOR` creation via UI (`THROW 51216`). `users.student_number` is nullable `NVARCHAR(40)` with a filtered unique index `UX_users_student_number_present`.
- **Grade slips & student portal:** `SlipService::buildSnapshot()` reads only subject/unit/section/mark/normalized %/SEAIT grade (no component scores). Public verification returns validity status only (`VALID`/`SUPERSEDED`/`REVOKED`/`INVALID`). `student/grades/index.blade.php` shows only `SUBMITTED`/`FINAL` headline rows.
- **Frontend & PHP environment:** `package.json` has zero runtime JS dependencies (Vite 8 build only). PHP 8.4 has `zip`, `xml`, `SimpleXML`, `dom`, `gd`, `mbstring`, `fileinfo`, `bcmath`, `intl`, `sqlsrv`, `pdo_sqlsrv` already enabled.

---

## 1. Multi-Item Columns per Category

### 1.1 Structure

Introduce a versioned formula type **`WEIGHTED_COMPONENTS_V2`** alongside the existing **`WEIGHTED_COMPONENTS`** (v1 stays intact and read/submit-compatible for legacy records and tests):

```json
{
  "formula_type": "WEIGHTED_COMPONENTS_V2",
  "version": 1,
  "calculation_precision": "DECIMAL_FIXED_SCALE_8",
  "aggregation_default": "TOTAL_POINTS",
  "components": [
    {
      "code": "QUIZZES",
      "label": "Quizzes",
      "weight_percent": "30.00",
      "aggregation": "TOTAL_POINTS",
      "items": [
        { "code": "Q1", "label": "Quiz 1", "maximum_score": "20.00" },
        { "code": "Q2", "label": "Quiz 2", "maximum_score": "30.00" },
        { "code": "Q3", "label": "Quiz 3", "maximum_score": "50.00" }
      ]
    },
    {
      "code": "OUTPUTS",
      "label": "Outputs",
      "weight_percent": "30.00",
      "aggregation": "TOTAL_POINTS",
      "items": [
        { "code": "O1", "label": "Lab 1", "maximum_score": "100.00" },
        { "code": "O2", "label": "Project", "maximum_score": "100.00" }
      ]
    },
    {
      "code": "EXAMS",
      "label": "Exams",
      "weight_percent": "40.00",
      "aggregation": "TOTAL_POINTS",
      "items": [
        { "code": "MIDTERM", "label": "Midterm Exam", "maximum_score": "100.00" },
        { "code": "FINAL", "label": "Final Exam", "maximum_score": "100.00" }
      ]
    }
  ]
}
```

- **Item codes:** `[A-Z0-9_]{1,30}`, unique within the formula (or within component; **globally unique across the formula** is simpler and eliminates ambiguity on CSV/XLSX import headers).
- **Item caps:** Recommend max `20` components, max `100` items total per section (protects UI usability, `OPENJSON` cost, and spreadsheet import bounds).
- **Formula immutability:** Same rule as v1 (`usp_SaveGradeFormula`) — once any `DRAFT`, `SUBMITTED`, or `FINAL` grade entry references a formula version, `locked_at_utc` is stamped and editing is blocked. Adding a new Quiz column mid-term **before submission** requires an explicit "Create new formula version + copy draft scores" helper (never mutating a locked formula in place; see Open Decision D3).

### 1.2 Category Aggregation: Total Points vs Average of Percentages

| Criterion | Total Points (`sum(S_j) / sum(M_j) * W_i`) | Average of Percentages (`avg(S_j / M_j) * W_i`) |
|---|---|---|
| Matches typical Excel class record | **Yes** (`=SUM(C5:G5)/SUM(C$4:G$4)*30`) | Requires helper % column per item |
| Natural item weighting | A 50-pt quiz weighs 5x a 10-pt quiz automatically | A 10-pt pop quiz weighs the same as a 50-pt exam |
| Intermediate rounding risk | **None** — single division per category at scale 16 | Division per item accumulates rounding error |
| T-SQL recomputation simplicity | Trivial `SUM(score) / SUM(max)` | Requires per-item ratio accumulation |
| Excused item handling | Exclude item's `max` from `SUM(max)` cleanly | Exclude item from count `N` |

**Recommendation: `TOTAL_POINTS` as the default (and MVP-only unless Kirby requests both).** If some SEAIT departments require equal-weight quiz averaging regardless of max points, `aggregation` is already a per-component field in v2 JSON, so `EQUAL_WEIGHT_AVERAGE` can be enabled cleanly as an opt-in without schema changes.

### 1.3 Weighted Formula Integration

For each component `i` with weight `W_i` (`sum(W_i) = 100.00`):

- **`TOTAL_POINTS`:** `C_i = (sum(S_j) / sum(M_j)) * W_i` over all non-`EXCUSED` items `j` in component `i`.
- **`EQUAL_WEIGHT_AVERAGE` (if enabled later):** `C_i = (sum(S_j / M_j) / count_non_excused) * W_i`.
- **Final raw percentage:** `P = sum(C_i)` rounded **once** at scale `8` (`DECIMAL_FIXED_SCALE_8`, `RoundingMode::HalfUp`).
- **Normalized % & SEAIT grade:** Passed through existing `GradeConverter::convert()` (`SEAIT-T7-2-HALFUP-V1`), completely unchanged.

### 1.4 Missing, Zero, Unscored, and Excused Item Handling

Each cell in `component_scores_json` (v2) has an explicit representation:

```json
{
  "schema": "ITEMS_V1",
  "categories": {
    "QUIZZES": {
      "items": {
        "Q1": { "status": "SCORED", "score": "18.00" },
        "Q2": { "status": "EXCUSED", "score": null },
        "Q3": { "status": "MISSING", "score": null }
      },
      "summary": {
        "earned": "18.00000000",
        "possible": "20.00000000",
        "contribution": "27.00000000"
      }
    }
  }
}
```

| Item status | UI display | Counts in numerator? | Counts in denominator? | Allowed in DRAFT? | Allowed on SUBMIT? |
|---|---|---|---|---|---|
| `UNSCORED` (blank / omitted) | empty cell | No | No | Yes | **No** (blocks submission) |
| `SCORED` with `0` | `0` | Yes (`+0`) | Yes (`+max`) | Yes | Yes |
| `SCORED` with `0..max` | numeric | Yes (`+score`) | Yes (`+max`) | Yes | Yes |
| `MISSING` (unexcused miss) | `M` pill (amber) | No (flag only) | No (flag only) | Yes | **No** (must resolve to `0`, `EXCUSED`, or `INC`/`DR` mark) |
| `EXCUSED` (approved excuse) | `EX` pill (muted) | Excluded | Excluded | Yes | Yes (unless *all* items in category are `EXCUSED`) |

- **All-excused category guard:** If a student has every item in a weighted component marked `EXCUSED` (category denominator = `0`), **fail closed** on submission with a clear message (*"Cannot compute Quizzes for <student>: all items are excused. Assign an INC/DR mark or confirm policy."*). Never silently redistribute weights across categories, because that changes the approved formula implicitly.
- **No silent zero-filling:** A blank or `MISSING` cell must never be silently treated as `0` during submission. Provide an explicit bulk helper action (`Fill ungraded/missing as 0`) with a confirmation dialog so the instructor owns the decision.
- **Optional excuse reason:** Store a concise `note` (max 200 chars, excluded from grade calculation) when an item is marked `EXCUSED` — see Open Decision D4 for whether a note is required or optional.
- **Backward compatibility for `summary`:** `usp_SubmitGradeSheet` and `LedgerVerifier` **recompute** `earned`, `possible`, and `contribution` from `items` + `definition_json`; they never trust the stored `summary` block.

---

## 2. Attendance Recording Column(s)

### 2.1 Handbook Rules (`SEAIT_DECISION_BRIEF.md` Item 4)

Both handbook provisions apply simultaneously:
1. **§7.1.3 (Maximum Allowable Absences):** A student who incurs absences (**including absences converted from tardiness per §7.1.1**) in **>= 20%** of the total class hours in the semester shall be given a failing grade of `5.0`. A faculty member may exempt a student who exceeds the 20% limit, **subject to the College Dean's approval**.
2. **§7.3 (No Grade Adjustments):** Any addition or deduction to a student's final grade for co-curricular activities, attendance, or misconduct is **prohibited**.

### 2.2 Structural Separation from Grade Calculation

To enforce §7.3 *by construction*:
- Attendance **never** appears as a weighted component in `FormulaEngine`.
- Attendance **never** adds or subtracts points or percentage from `percentage_raw`, `percentage_normalized`, or `seait_grade`.
- Attendance **never** lives inside `grade_entries.component_scores_json` or `grade_content_hash`, so recording an absence or Dean exemption does not silently alter or cause `CURRENT_STATE_MISMATCH` on a sealed `SUBMITTED` grade entry.

### 2.3 Recorded Fields & Flag Calculation

Two granularity options (see **Section 6** and **Open Decision D5**):

- **Summary-level (Recommended MVP — fits within 18 tables):**
  - On `class_sections`: `total_class_hours DECIMAL(6,2) NULL` (set by Registrar or Instructor; required to activate percentage calculation).
  - On `enrollments`:
    - `absent_hours DECIMAL(6,2) NOT NULL DEFAULT 0` (direct absences)
    - `tardy_absent_hours DECIMAL(6,2) NOT NULL DEFAULT 0` (equivalent absent hours from tardiness, per §7.1.1; instructor-recorded because the handbook conversion ratio should be confirmed before automating)
    - `attendance_exemption_status VARCHAR(16) NOT NULL DEFAULT 'NONE'` (`NONE` | `REQUESTED` | `APPROVED` | `REJECTED`)
    - `attendance_exemption_reason NVARCHAR(500) NULL`
    - `attendance_exemption_decided_by BIGINT NULL` (FK → `users.user_id`, must be `COLLEGE_DEAN` scoped to section)
    - `attendance_exemption_decided_at_utc DATETIME2(6) NULL`
- **Computed flag (derived, never stored as a grade):**
  - `effective_absent_hours = absent_hours + tardy_absent_hours`
  - `absence_percent = (total_class_hours > 0) ? (effective_absent_hours / total_class_hours) * 100 : NULL`
  - `attendance_flag = (absence_percent !== null && absence_percent >= 20.0)` (exact decimal comparison, no float drift).

- **Session-level (Optional Phase 2 / Option B — +1 table `attendance_records`):**
  - Date-by-date roll call (`PRESENT`, `ABSENT`, `TARDY`, `EXCUSED`) with hours per meeting, summing into `absent_hours` / `tardy_absent_hours`. Recommended only if Kirby wants BAKAS to replace a daily attendance sheet rather than record semester totals.

### 2.4 Surfacing the `>=20%` Flag Without Auto-Changing Sealed Grades

| Stage | Behavior |
|---|---|
| Gradebook grid (Draft) | Dedicated **read-only or inline summary group** visually separated from weighted score columns (labeled *"Attendance (non-graded, §7.3)"*): `Abs hrs`, `Tardy eq.`, `Abs %`, and status pill (`OK` / `>=20% flag` / `Exempted (Dean)`). |
| Pre-submit review screen (`/sections/{id}/submit`) | Lists every student with `>=20%` absences and no approved Dean exemption as a **warning callout** (not an automatic grade overwrite). Instructor explicitly chooses: (a) enter/submit `5.0`? No — wait: per §7.3 and FormulaEngine, a student with high academic scores cannot be forced to `5.0` *unless* the system supports an **explicit, attested attendance-failure override** or **blocks submission pending action**. **Recommendation:** Keep alert-only in MVP + surface a *"Request Dean exemption"* action for the instructor and an explicit warning banner at submit time; do **not** auto-mutate `seait_grade` to `5.0`! (See **Open Decision D6** on whether `>=20%` unexempted should warn-only vs block submit vs allow attested `5.0` override.) |
| Dean Queue | Add an **Attendance Exemptions** section/tab scoped identically to `COLLEGE_DEAN` section scoping (`college_dean_user_id` or dept fallback). Approving/rejecting requires fresh TOTP (consistent with academic decisions), writes an `audit_logs` event (`ATTENDANCE_EXEMPTION_DECIDED`), and leaves sealed grades untouched. |
| After submission (sealed grades) | If a student later crosses `>=20%` or a Dean approves/rejects an exemption **after** submission, the flag updates cleanly on the Attendance view and Deadline/Flag tracker; the **sealed grade entry stays untouched**. If the academic grade itself must change, the instructor files a standard **grade-change request** (noting §7.3.5(1) if passing → `5.0` requires SEAIT clarification — flagged in Open Decision D6!). |

---

## 3. Spreadsheet Grid UX

### 3.1 Architecture Choice: Native Grid Only

- **No third-party Excel embed** (no Handsontable/AG Grid/SheetJS commercial or heavy bundles, no iframes, no external CDNs).
- **No arbitrary Excel formulas** (`=SUM(...)`, `=IF(...)`, etc.) in cells.
  - **Why:** (1) Formula strings introduce formula/expression-injection risk and nondeterministic evaluation between browsers, PHP, and SQL Server. (2) `dbo.usp_SubmitGradeSheet` authoritatively recomputes every numeric entry in T-SQL and rejects mismatches. (3) Institutional policy mandates one approved, auditable, versioned formula per section (`WEIGHTED_COMPONENTS_V2`), not ad-hoc per-cell formulas.

### 3.2 Layout & Visual Hierarchy

Extend the existing progressive-enhancement grid (`resources/views/instructor/sections/gradebook.blade.php` + `resources/js/gradebook.js`):

- **Two-tier grouped `<thead>`:**
  - Row 1 (category bands): Sticky `Student` | `State & Mark` | `Quizzes (30%)` (colspan) | `Outputs (30%)` (colspan) | `Exams (40%)` (colspan) | `Computed` (Raw %, Norm. %, Grade) | `Attendance (non-graded)` | Sticky `Actions`.
  - Row 2 (item columns): `Q1 /20`, `Q2 /30`, `Q3 /50`, **`Sub.`** (read-only live subtotal), etc.
- **Collapse/expand category toggle:** Instructors can collapse any category to show only its subtotal column, keeping the active category comfortably visible on `1366×768` without endless scrolling.
- **Sticky left column (`Student`: alphabetical by `display_name`, with `student_number` muted underneath)** and **sticky right `Actions` column** (reusing Batch B floating/flipping `<x-row-actions>` with `z-index: 80` fix).
- **Color coding & legend:** Soft tint per category header, amber border on `MISSING` cells, muted italic badge on `EXCUSED`, crimson outline + inline `role="alert"` message on out-of-range/invalid input.

### 3.3 Keyboard Navigation, Paste, and Fill-Down

| Interaction | Behavior |
|---|---|
| `ArrowUp` / `ArrowDown` | Move vertically to same item column in previous/next editable student row; select value. |
| `ArrowLeft` / `ArrowRight` | Move horizontally between editable cells when caret is at edge (existing behavior extended across items + attendance). |
| `Tab` / `Shift+Tab` | Standard DOM focus order (left-to-right across editable cells, never trapped). |
| `Enter` / `Shift+Enter` | Move down/up in the same column (matches Excel!). *(Change from current `Enter → next cell` to Excel-familiar `Enter → down`, with `Tab` moving right — confirm in UX review.)* |
| **Multi-cell paste from Excel / Sheets** | Intercept `paste` on `[data-score-input]`: parse TSV (`\t`) / CRLF (`\r\n`) clipboard matrix (reject >500 rows × >100 cols), trim whitespace, recognize `EX` / `EXCUSED` and `M` / `MISSING` tokens (case-insensitive) and decimals, populate starting at active cell downward/rightward across **editable** cells only (never overwriting locked rows or formula subtotals), run validation on every touched cell, show a toast summary (*"Pasted 24 cells (2 invalid highlighted)"*), and batch-queue autosave for modified rows. |
| **Fill-down (`Ctrl+D` or column menu "Fill down")** | Copies active cell value (or status `EX`/`M`) into selected/empty cells below within the same column — guarded by confirmation if overwriting existing non-empty values. |
| **No drag-handle trap** | Keep fill-down keyboard/button driven instead of pointer-only corner dragging so touch/keyboard/screen-reader users have parity. |

### 3.4 Validation, Autosave, and Concurrency

- **Client-side validation (advisory only):** Immediately flags non-numeric text, `< 0`, `> item.maximum_score`, `> 8` decimals, and computes live category subtotals, `Raw %`, `Norm. %`, and `Grade` preview using the same `computeRow()` math (matching `FormulaEngine`).
- **Server-side validation (authoritative):** Re-validates every item score, max bound, status, formula lock, and section lock inside `GradebookController` + `dbo.usp_SaveGradeDraft`.
- **Draft autosave:**
  - Keep existing **per-row debounced `fetch` (`800ms`)** using `PUT` to the existing draft route (with a **batch endpoint** `PUT /sections/{section}/drafts/batch` for multi-cell Excel paste so pasting 35 students fires **1 request** instead of 35!).
  - **Optimistic concurrency:** Send `row_version_hex` on each row draft update to prevent silent overwrite when two tabs edit the same section; return `409 Conflict` with clear toast + reload prompt.
  - Status indicator states aligned with existing `autosave-indicator`: `Saving…`, `Saved HH:MM`, `Unsaved changes`, `Couldn't save: <reason>`. Keep `beforeunload` guard while dirty rows exist.
  - **Partial drafts allowed:** Unlike v1 (which currently requires *every* component score to save a draft at `GradebookController.php:392-396`), v2 **must allow saving incomplete drafts** (blank/`UNSCORED` items permitted while grading progresses over a semester!). `percentage_raw`, `percentage_normalized`, and `seait_grade` stay `NULL` until all non-excused items are scored — matching existing `CK_grade_mark_values` (`entry_state IN ('DRAFT','VOIDED') AND all 3 NULL`).
  - **Submission stays fail-closed:** `usp_SubmitGradeSheet` rejects any sheet with `UNSCORED` or `MISSING` items.

### 3.5 Responsive Behavior (`1366×768` and `390×844`)

- **Desktop `1366×768`:** Full spreadsheet grid with category collapse toggles, Batch B scroll hint (`Scroll horizontally to see more columns.`), inset scroll shadows, compact cell widths (`72–80px` score inputs), and sticky student + actions columns. Typical 3-category × 3-item layout fits cleanly with 1–2 categories expanded at once; collapsing unused categories eliminates horizontal scrolling.
- **Mobile `390×844`:** Avoid cramped 15-column horizontal spreadsheet editing on phones. Provide a **single-student card/editor view** (or category tab filter showing 1 category at a time) when viewport `< 768px`, keeping zero page-level horizontal overflow (`scrollWidth <= innerWidth`), 44px touch targets, and full `axe-core` compliance.

### 3.6 Accessibility

- Native semantic `<table>` with `scope="col"`, `colgroup` / `colspan` + `headers` attributes (or `aria-labelledby`) tying every score cell to both its Category and Item header (`"Quizzes, Quiz 2 (max 30), Ana Reyes"`).
- Distinct `<label class="sr-only">` per input; errors wired via `aria-invalid="true"` + `aria-describedby` + `role="alert"`.
- Live region (`aria-live="polite"`) announces autosave results, paste summary counts, and category collapse state.
- **Focus visibility:** Preserve Batch B `outline-offset: -2px` inside `.gradebook-wrap` so rings never clip at sticky boundaries.
- **High-contrast status cues:** Never rely on color alone — pair amber/muted tints with explicit text badges (`MISSING`, `EXCUSED`, `>=20%`).

---

## 4. Import / Export

### 4.1 Library / Parser Choice

PHP 8.4 in both local Laragon and CI already ships `zip`, `xml`, `SimpleXML`, `dom`, `mbstring`, and `fileinfo`.

| Option | Pros | Cons |
|---|---|---|
| **A. Minimal native OOXML (`.xlsx`) + `fgetcsv` (`.csv`)** | Zero new dependencies, zero supply-chain/audit risk, tiny attack surface, full control over zip-bomb/XXE limits | Handles single-sheet tabular `.xlsx` only (no styling richness beyond basic headers/column widths/number formats) |
| **B. `openspout/openspout`** | Battle-tested streaming XLSX/CSV reader & writer, small footprint, no formula execution | Adds 1 composer dependency (requires explicit approval per `AGENTS.md`) |
| **C. `phpoffice/phpspreadsheet`** | Feature-rich Excel styling | **Not recommended** — heavy dependency tree, built-in formula engine increases attack surface and memory footprint |

**Recommendation:** **Option A (minimal native OOXML + CSV)** for zero-dependency security, or **Option B (`openspout/openspout`)** if Kirby wants richer Excel formatting (frozen panes, styled headers, cell protection hints). Flagged in **Open Decision D2**.

### 4.2 CSV / XLSX Roster Import (Registrar Only)

- **Columns (header-matched, order-independent, case-insensitive):**
  - Required: `student_number`, `display_name` (or `last_name` + `first_name` + optional `middle_name`, normalized deterministically to `"Last, First M."` or `"First Last"` — see **Open Decision D7**).
  - Optional: `email` (required only when queueing/creating a new student account), `enrollment_status` (default `ENROLLED`; allowlisted `ENROLLED|DROPPED|WITHDRAWN|COMPLETED`).
- **Sorting:** Roster preview and gradebook remain sorted **alphabetically by `display_name`** (or `last_name, first_name` if split name columns are adopted).
- **Two-step preview → commit:**
  1. Upload CSV/XLSX → validate file safety → parse rows → match against `users` by normalized `student_number` → show preview table categorizing every row:
     - `READY_ENROLL` — matched active student, not yet on section roster.
     - `ALREADY_ENROLLED` — skipped (idempotent; shows current status).
     - `NAME_MISMATCH` — `student_number` matches existing user, but name differs materially → **flagged for human review; never silently overwrites `users.display_name`**.
     - `DUPLICATE_IN_FILE` — repeated `student_number` inside upload → **rejected** (error).
     - `NEEDS_ACCOUNT` — no matching `student_number` in `users` → routed per Section 5.
     - `INVALID_ROW` — missing required fields, malformed email, invalid status, non-STUDENT role collision (`student_number` belongs to staff).
  2. Downloadable **error/conflict report CSV** (formula-injection escaped).
  3. Commit enrolls only `READY_ENROLL` rows in one transaction via `dbo.usp_SaveEnrollment` (or a batch wrapper), writing an `audit_logs` summary (`ROSTER_IMPORT_COMMITTED`: file SHA-256, counts, actor, section ID).

### 4.3 CSV / XLSX Score Import (Instructor, Own Sections Only)

- **Template download:** Provide **"Download gradebook template (.xlsx / .csv)"** pre-filled with the section's enrolled students (alphabetical, `student_number` + `display_name`), active formula item columns with max-score subheader row (`Quiz 1 (max 20)`), and optional attendance columns.
- **Upload matching:**
  - Match students **strictly by `student_number`** against the section's enrolled roster (never create accounts or enrollments during score import!).
  - Match columns by item code/header label against the **active formula version**.
  - Block outright if section is locked (`SUBMITTED`/`FINAL` entries exist) — direct imports cannot bypass the grade-change workflow.
- **Validation & preview:**
  - Reject unknown students, duplicate students, unknown/mismatched columns, out-of-range scores (`<0` or `>max`), non-numeric strings other than `EX`/`EXCUSED`/`M`/`MISSING`, and formulas (`=SUM(...)` cells in CSV/XLSX are **rejected as error**, never evaluated!).
  - Show a diff preview (`old → new` per changed cell, unchanged count, error count, missing count) + downloadable error report.
  - Commit updates `DRAFT` rows only inside a single transaction with optimistic `row_version` checks, logging `GRADE_SCORES_IMPORTED` in `audit_logs` (file SHA-256, rows updated, skipped, actor).

### 4.4 Grade Sheet Export (XLSX / CSV)

- **Authorized roles:** Instructor (own sections), Registrar (all sections), Auditor (optional redacted? Recommend **no grade-sheet PII export for Auditor**; Auditor keeps ledger verification).
- **Columns:** `student_number`, `display_name`, `entry_state`, `mark_type`, item columns (with max score metadata row), category subtotals (computed server-side), `percentage_raw`, `percentage_normalized`, `seait_grade`, optional attendance columns (`absent_hours`, `tardy_absent_hours`, `absence_percent`, `attendance_flag`).
- **Headers & metadata:** Section code, term, formula version no., formula hash prefix, converter version (`SEAIT-T7-2-HALFUP-V1`), export timestamp in PHT/UTC, watermark note (`DRAFT` vs `SUBMITTED`).
- **Content-Type & cache:** `Cache-Control: no-store, private`, `Content-Disposition: attachment; filename="bakas-gradebook-{section}-{timestamp}.{ext}"`, `X-Content-Type-Options: nosniff`.
- **Audit:** Log `GRADE_SHEET_EXPORTED` (`section_id`, `format`, `row_count`, `actor_user_id`, `role_code`).

### 4.5 File Safety & Evidence/Quarantine Rules

| Control | Limit / Rule |
|---|---|
| File types | Allowlist: `.csv` (`text/csv`, `text/plain`), `.xlsx` (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`). Reject `.xls`, `.xlsm`, `.xlsb`, `.ods`, `.zip`, executables. |
| Size limits | CSV: **max 2 MB**; XLSX: **max 5 MB**. |
| Dimension caps | Max **500 data rows**, max **100 item columns** per upload. |
| XLSX zip-bomb & XXE guards | Max **50** zip entries; max **25 MB** total uncompressed size; max **20:1** compression ratio; reject `vbaProject.bin` (macros) and encrypted packages; parse XML with `LIBXML_NONET | LIBXML_NOCDATA` and forbid DOCTYPE/entity expansion. |
| **Formula-injection escaping (export)** | **CSV:** Any text cell whose trimmed or raw value starts with `=`, `+`, `-`, `@`, `\t`, `\r`, or `\n` is prefixed with `'` (apostrophe) before RFC 4180 quoting. **XLSX:** All non-numeric cells written explicitly as string type (`t="inlineStr"` / shared string), **never** as `<f>` formula nodes; numeric scores written as `t="n"`. |
| **Malware scanning & quarantine** | Reuse existing `App\Support\Evidence\EvidenceScanner`! Before parsing any uploaded file, run `$this->scanner->scan($tempPath)`: `INFECTED` or `UNAVAILABLE` → **fail closed**, reject upload, log `SECURITY / IMPORT_SCAN_REJECTED`. When scanner is unconfigured (dev), still allow **ephemeral preview-only parsing** with strict zip/XXE/size/MIME limits and an explicit UI note (*"Scanner not configured; file is parsed in-memory/temp only and deleted immediately."*). Do **not** persist raw uploaded spreadsheets in `storage/app/evidence` unless institutional policy requires retaining raw import files (if retained, they MUST use `ev1:<uuid>.<ext>:<sha256>` + `EvidenceScanState` fail-closed quarantine!). |

---

## 5. Auto Student Accounts from Roster Import

### 5.1 Separation-of-Duties Conflict (Critical Design Constraint)

Current BAKAS architecture strictly enforces:
- `dbo.usp_ProvisionUser` allows **`ADMINISTRATOR` only** (`THROW 51201`).
- Administrators **cannot view grades**.
- Registrars manage sections/rosters/slips, **not accounts**.
- Instructors manage grades for assigned sections, **not rosters or accounts**.

Letting an **Instructor** silently auto-create user accounts would directly violate BAKAS's maker-checker / separation-of-duties model and introduce account-takeover / fake-student-injection risk.

### 5.2 Account Creation Scope Options

| Option | Who imports roster? | Who creates missing student accounts? | SoD impact |
|---|---|---|---|
| **Option 5A — Strict SoD (Recommended)** | **Registrar** | **Administrator** reviews & executes queued student-only batch from the Registrar's unmatched report | **Preserves current SoD 100%.** Zero relaxation of `usp_ProvisionUser`. |
| **Option 5B — Narrow Registrar Student Provisioning** | **Registrar** | **Registrar** creates `STUDENT`-only accounts in the same import commit (`usp_ProvisionStudentBatch`) | **Weakens Admin-only provisioning.** Requires explicit Kirby decision + `DECISION_REGISTER` update. Still blocks non-`STUDENT` roles, `must_change_password = 1`, unique `student_number`, full audit. |
| **Option 5C — Instructor Roster Import** | Instructor | Anyone | **REJECTED.** Violates section assignment and separation of duties. |

### 5.3 Matching, Provisioning, and Conflict Rules

1. **Match strictly by `student_number`** (trimmed, normalized uppercase/hyphen policy, matched against unique filtered index `UX_users_student_number_present`). Never match or merge by name alone!
2. **Duplicate / conflict handling (never silent merge):**
   - `student_number` exists with same email & compatible name → **Match & enroll** (no account change).
   - `student_number` exists with different `display_name` → **Conflict flag** (`NAME_MISMATCH`), held for manual review.
   - `student_number` missing, `email` already exists on another account → **Conflict flag** (`EMAIL_COLLISION`), blocked — never link or overwrite the existing user.
   - `student_number` belongs to non-`STUDENT` role → **Hard reject** (`ROLE_COLLISION`).
   - Duplicate `student_number` or `email` within the same CSV/XLSX → **Hard reject** both rows with line numbers.
3. **New student account defaults:**
   - `role_code = 'STUDENT'` (hardcoded, never read from CSV).
   - `is_active = 1`.
   - `must_change_password = 1` (forced change on first login at `/first-login-password`).
   - `student_number` required & non-empty.
   - Temporary password: `Str::password(20)` hashed with Argon2id (`Hash::make()`).
   - **Delivery:** Returned **exactly once** in a `Cache-Control: no-store, private` printable/CSV credential sheet (formula-escaped!). Never stored in DB plaintext, never flashed to session, never logged, never emailed in plaintext.
   - **Email:** If CSV omits email and institutional domain format is not approved, either require `email` in CSV (**recommended** — avoids inventing fake emails) or generate a synthetic placeholder only in dev seeders.
4. **Audit trail:**
   - Per created account: `USER_PROVISIONED` (via `usp_ProvisionUser`) + `ADMIN_BULK_STUDENT_PROVISIONED` (batch ID, `student_number`, `source_file_sha256`, actor).
   - Per enrollment: `ENROLLMENT_SAVED` + `ROSTER_IMPORT_COMMITTED` (counts, conflicts skipped, SHA-256).
5. **Student viewing of item breakdown (optional):**
   - Controlled by `config/bakas.php` flag `gradebook.student_item_breakdown_visible` (default **`false`** until SEAIT/Kirby confirms).
   - When enabled, students see itemized scores **only for their own `SUBMITTED`/`FINAL` entries** (never drafts, never classmates, never internal raw notes). Attendance summary visibility follows the same flag or a separate `student_attendance_visible` toggle.

---

## 6. Database Schema & Grant Impact

Current baseline: **`18` tables / `28` procedures / `27` procedure grants + `1` sequence grant (`seq_grade_slip_id`) / `30` migrations**.

### 6.1 Option A — Stay Within 18 Tables (Recommended for Minimal Risk)

Reuses the existing JSON + hash architecture; adds **nullable columns only** on existing tables:

| Table | Change | Purpose |
|---|---|---|
| `class_sections` | Add `total_class_hours DECIMAL(6,2) NULL` | Denominator for `>=20%` attendance flag |
| `enrollments` | Add `absent_hours DECIMAL(6,2) NOT NULL DEFAULT 0`, `tardy_absent_hours DECIMAL(6,2) NOT NULL DEFAULT 0`, `attendance_exemption_status VARCHAR(16) NOT NULL DEFAULT 'NONE'` (+ `CHECK`), `attendance_exemption_reason NVARCHAR(500) NULL`, `attendance_exemption_decided_by BIGINT NULL` (FK `users`), `attendance_exemption_decided_at_utc DATETIME2(6) NULL` | Non-graded attendance (§7.1.3 & §7.3) cleanly outside sealed `grade_entries` |
| `grade_formula_versions` | **No schema change** | Stores `WEIGHTED_COMPONENTS_V2` in `definition_json` (already `NVARCHAR(MAX)` + `ISJSON` + `definition_hash`) |
| `grade_entries` | **No schema change** | Stores `ITEMS_V1` in `component_scores_json` (already `NVARCHAR(MAX)` + `ISJSON` + `grade_content_hash`) |
| `grade_change_requests` | **No schema change** | Stores proposed `ITEMS_V1` in `proposed_component_scores_json` |

- **New/updated procedures:**
  - *Modified* (`CREATE OR ALTER`, no grant count change):
    - `usp_SaveGradeFormula` (allow `WEIGHTED_COMPONENTS_V2` validation note; hash check unchanged).
    - `usp_SaveGradeDraft` (allow `NULL` computed percentage/grade when draft is incomplete).
    - `usp_SubmitGradeSheet` (branch on `formula_type`: v1 unchanged, v2 recomputes item aggregation + skips `EXCUSED` + rejects `UNSCORED`/`MISSING` + rejects 0-denominator category).
    - `usp_ApplyApprovedGradeChange` (handles `ITEMS_V1` JSON identically as canonical string + content hash).
  - *New* (add to `03_grant_application_execute.sql` & update `HygieneConfigurationTest` exact pin):
    - `usp_SaveAttendanceSummary` (+1: Instructor updates `absent_hours` / `tardy_absent_hours` on own section enrollments; logs `ATTENDANCE_UPDATED`).
    - `usp_DecideAttendanceExemption` (+1: Instructor requests; `COLLEGE_DEAN` approves/rejects with TOTP; logs `ATTENDANCE_EXEMPTION_DECIDED`).
    - *(Optional if Option 5B chosen)* `usp_ProvisionStudentBatch` (+1).
- **Restore counts (Option A):** **`18` tables / `30` procedures / `29` procedure grants + `1` sequence grant** (update `03_grant_application_execute.sql`, `HygieneConfigurationTest`, `README.md`, `DocsTruthAutocompleteTest`, and docs).

### 6.2 Option B — Normalized Extra Tables (If Daily Roll-Call or Persisted Import Batches Needed)

Adds **2–3 tables** (`20–21` total):
1. `attendance_records` — `(attendance_record_id, enrollment_id, session_date, status, hours_absent, tardy_hours_equiv, recorded_by, updated_at_utc)` for date-by-date roll call.
2. `import_batches` — `(batch_id, section_id, batch_type, uploaded_by, file_sha256, status, summary_json, payload_json, created_at_utc, committed_at_utc)` for persisted Registrar → Admin provisioning queues (needed if Option 5A queues across logins instead of exporting a CSV handoff to Admin!).
3. *(Optional)* `grade_entry_items` — **NOT recommended** as source of truth, because duplicating JSON item scores into child rows splits the sealed hash basis and complicates `usp_SubmitGradeSheet` + `LedgerVerifier` reconciliation.

**Recommendation:**
- **Grade items & formulas:** Definitely **JSON inside existing columns** (1:1 sealed ledger integrity, zero split-brain).
- **Attendance & provisioning queue:** Start with **Option A (18 tables)** using summary columns on `enrollments` + CSV handoff for Admin provisioning — **or** add **just `import_batches` (`19` tables)** if Kirby wants an in-app Registrar → Admin pending-student queue, and **`attendance_records` (`20` tables)** only if daily roll-call is required.

### 6.3 Migration of Existing Single-Cell Component Data

- **Zero destructive migration required.** Existing rows in `grade_formula_versions` keep `formula_type: 'WEIGHTED_COMPONENTS'` and existing `grade_entries` keep flat `{ "QUIZZES": "85", ... }`.
- **Sealed ledger events are NEVER rewritten.** Re-verifying historical `GRADE_SUBMITTED` events keeps passing identically.
- **UI compatibility:** If a section uses a v1 formula, the gradebook renders the existing single-cell-per-component view (or offers a read-only banner: *"Legacy single-score formula v1. Create a new v2 formula for a new section to use multiple items."*). Never silently convert a locked v1 formula into v2, because that would invalidate `definition_hash` and `grade_content_hash`!
- **Draft-only optional upgrade:** For an *unsubmitted* v1 draft section, an explicit one-click **"Upgrade draft formula to v2 (1 item per component)"** helper can create a v2 formula where each component becomes 1 item with the same `maximum_score` and `weight_percent`, copying the draft score into that item — leaving history immutable.

---

## 7. Integrity, Sealing, Ledger & Downstream Workflows

### 7.1 Draft vs Submitted Sealing

- **Drafts (`entry_state = 'DRAFT'`):** Mutable via `usp_SaveGradeDraft` (and batch draft save); **partial item scores allowed**; `percentage_raw`, `percentage_normalized`, `seait_grade` stay `NULL` until complete. No ledger event written on draft save (audit log `GRADE_DRAFT_SAVED` / `GRADE_SCORES_IMPORTED` only).
- **Submitted (`entry_state = 'SUBMITTED'`):** Requires fresh TOTP + attestation + **100% roster completeness** + zero `UNSCORED`/`MISSING` items + zero all-excused categories + exact **T-SQL recomputation match** in `usp_SubmitGradeSheet`. Locks entry and stamps `grade_formula_versions.locked_at_utc`.

### 7.2 What Is Sealed in the Ledger Payload

`GRADE_SUBMITTED` (and `GRADE_CHANGE_APPLIED`) `payload` keeps the **exact existing top-level keys** (no breaking `schema_version` bump needed for envelope header `BAKAS-LEDGER-EVENT-V1`!):

```json
{
  "grade_entry_id": 42,
  "enrollment_id": 108,
  "formula_version_id": 7,
  "entry_state": "SUBMITTED",
  "attestation": "...",
  "mark_type": "NUMERIC",
  "component_scores": {
    "schema": "ITEMS_V1",
    "categories": {
      "QUIZZES": {
        "items": {
          "Q1": { "status": "SCORED", "score": "18.00" },
          "Q2": { "status": "EXCUSED", "score": null }
        }
      }
    }
  },
  "percentage_raw": "88.50000000",
  "percentage_normalized": "88.5",
  "seait_grade": "1.9"
}
```

- **Important normalization rule:** Omit derived `summary` sub-totals from the sealed `component_scores` object (or include them canonically computed — **omitting** them is cleaner and smaller, since `raw`, `normalized`, `grade`, and `formula_version_id` uniquely determine them!).
- **Canonicalization & hashing:** Reuses `CanonicalJson::encode()` (UTF-8 no BOM, NFC normalization, lexicographically sorted keys, fixed-scale decimal strings, no binary floats!). `LedgerCrypto::contentHash()` computes SHA-256 over canonical payload; `LedgerCrypto::entryHash()` computes HMAC-SHA-256 chain hash identically.
- **`LedgerVerifier::reconcileCurrentGrades()`:** **Works with zero logic breakage** because it already compares `CanonicalJson::encode($currentScores)` vs `CanonicalJson::encode($payload['component_scores'])`, `formula_version_id`, headline values, and `grade_content_hash`!
- **Attendance NOT sealed in grade payload:** Attendance lives on `enrollments` (audited via `audit_logs`, never hashed into `grade_content_hash`), keeping §7.3 structurally airtight.

### 7.3 Correction Workflow Impact

- `GradeChangeRequestController` reads the **entry's own `formula_version_id`**:
  - v1 → existing single-score inputs.
  - v2 → renders item-level score inputs + `SCORED`/`EXCUSED` selector (pre-filled with current item values so instructor only edits the changed item, e.g., fixing `Q2` from `12` to `18`!).
- Server recomputes `percentage_raw`, `percentage_normalized`, and `seait_grade` from the full proposed `ITEMS_V1` snapshot, enforces §7.3.5 cutoff and §7.3.5(1) downgrade block, and stores it in `proposed_component_scores_json`.
- `GradeChangeActionHash` (`BAKAS-TOTP-ACTION-V1`) continues hashing the exact headline old/proposed values unchanged.
- `ChangeApplicationController` + `usp_ApplyApprovedGradeChange` write `proposed_component_scores_json`, compute the new `grade_content_hash`, append `GRADE_CHANGE_APPLIED`, and supersede any `VALID` slip.
- **Reviewer UI (`changes/show.blade.php`):** Highlights the **item-level diff** (`Q2: 12.00 → 18.00`) alongside the old/proposed final grade (keeping Program Head student masking intact).

### 7.4 Concern Workflow, Grade Slips, and GWA Impact

- **Concerns:** Unchanged schema; optionally allow a student/instructor to mention an item code (`Q2`) in the message (no new column needed). Resolving a concern never changes a grade or item score by itself.
- **Grade Slips:** `SlipService::buildSnapshot()` and public verification (`VALID`/`SUPERSEDED`/`REVOKED`/`INVALID`) stay **100% unchanged** — official slips disclose subject-level final grades only, never raw quizzes or attendance.
- **GWA / Honors:** Still uncomputed in code (`SEAIT_DECISION_BRIEF.md` Item 3); item-level scores do not change GWA inputs (GWA uses final course grades × units only).

---

## 8. Phased Implementation Plan, Gates & Risks

Each phase runs on its own branch with checkpoint, tests first, Pint, PHPStan (`--memory-limit=512M`), `composer`/`npm` audits, full PHPUnit suite, `bakas_test` restore + `Msg 229` boundary check, screenshots + `axe-core` (`1366×768` + `390×844`) for UI phases, stop-and-report before merge/push.

| Phase | Scope | Schema / Grant Delta | Key Gate & Verification |
|---|---|---|---|
| **C-1: Engine & Formula V2** | `FormulaEngine` v2 (`WEIGHTED_COMPONENTS_V2`, `TOTAL_POINTS`, `EXCUSED`/`MISSING`/`UNSCORED`, all-excused guard), `formula-editor.js` multi-item builder, `usp_SaveGradeFormula` + `usp_SaveGradeDraft` (nullable partial drafts) + `usp_SubmitGradeSheet` v2 T-SQL recomputation, cross-layer rounding boundary tests, v1 backward-compat tests. | `0` new tables (`18`), `0` new procs (`28/27+1`). | Unit + SQL Server integration tests proving PHP === T-SQL recomputation across `0`, decimals, `EXCUSED`, repeating thirds, tamper `51351`, v1 untouched. |
| **C-2: Spreadsheet Grid UX** | Two-tier grouped header, category collapse toggles, `Enter` ↓ nav, multi-cell Excel TSV paste, `Ctrl+D` fill-down, `Fill ungraded as 0` helper, batch draft `PUT` endpoint, optimistic `row_version` `409` handling, mobile `<768px` student card/tab editor, item-level correction modal & diff view, optional student breakdown view (flag-gated). | `0` schema delta. RouteInventory delta flagged for batch endpoint. | Playwright/CDP checks: paste matrix from TSV, fill-down, collapse, autosave `409`, `0` axe violations, `0` mobile overflow at `390×844`, `1366×768` screenshots. |
| **C-3: Attendance (Non-Graded)** | `class_sections.total_class_hours` + `enrollments` attendance/exemption columns (or `attendance_records` if Kirby picks Option B), `usp_SaveAttendanceSummary` + `usp_DecideAttendanceExemption`, gradebook non-graded columns, submit warning callout, Dean exemption queue (TOTP + audit), deadline/flag tracker integration. | Option A: `18` tables / `30` procs / `29+1` grants. Update `03_grant_application_execute.sql` + `HygieneConfigurationTest`. | Tests proving attendance NEVER mutates `percentage_raw`/`seait_grade`/`grade_content_hash`, `>=20%` exact boundary (`19.99%` vs `20.00%`), Dean scope authz, `Msg 229` still holds. |
| **C-4: Import / Export (Scores & Roster)** | Native OOXML (or approved `openspout`) reader/writer, zip-bomb/XXE/macro/MIME/size guards, formula-injection escaping, gradebook template download, score import preview/diff/commit, grade sheet XLSX/CSV export, Registrar roster import preview/conflict report/commit + student-account handoff per Open Decision D1. | Option A: `18` tables (or `19` if `import_batches` chosen for in-app queue). RouteInventory delta flagged. | Fuzz/security tests: zip bomb, XXE payload, `.xlsm` rejection, `=CMD|...` formula-injection escaping on export, duplicate/name-mismatch/role-collision conflicts, no silent merge, `no-store` temp-password sheet. |

### Key Risks & Mitigations

| Risk | Mitigation |
|---|---|
| PHP vs T-SQL rounding divergence on `WEIGHTED_COMPONENTS_V2` | Compute at scale 16/38,16, round **once** at scale 8; test `74.95`, `99.35`, `1/3`, `2/3`, prime max scores (`7`, `13`, `35`) in both layers. |
| `usp_SubmitGradeSheet` complexity / cursor perf on 500×100 cells | Cap at `100` items / `500` students; set-based SQL aggregation inside `OPENJSON` rather than nested per-item cursors; benchmark 100-student × 30-item submit in CI. |
| Breaking legacy v1 tests/data | Strict `formula_type` branching; zero rewrite of existing ledger events or v1 formulas; regression tests run every existing gradebook/ledger test unchanged. |
| XLSX parser vulnerabilities (zip bomb, XXE, macro) | Strict zip entry/byte/ratio caps, `LIBXML_NONET`, reject `vbaProject.bin`, run `EvidenceScanner` when configured, ephemeral deletion. |
| Violating separation of duties on auto student accounts | Enforce Option 5A (Registrar stages/exports unmatched → Admin provisions) unless Kirby explicitly approves Option 5B. |
| Coverage gate regression | Keep new business logic in cohesive classes (`FormulaV2Calculator`, `SpreadsheetIo`, `AttendanceEvaluator`, `RosterMatcher`) with high unit+feature coverage; update `scripts/coverage-gate.php` only if requested. |

### Explicitly Out of Scope for Batch C

- Multi-account concurrent tabs in one browser (separate architectural decision).
- Converting inline Registrar creation forms to modals across all modules.
- User-defined Excel formulas, macros, merged-cell arbitrary templates, or third-party spreadsheet embeds.
- GWA / President's List / Dean's List / Latin Honors computation.
- Automated tardiness-to-absence conversion ratio (until SEAIT supplies §7.1.1 rule).
- Automated INC completion deadline / auto-conversion to `5.0` (open in `DECISION_REGISTER`).
- Emailing student credentials or temporary passwords.
- Public slip verification disclosing item-level scores or attendance.

---

## 9. Decisions for Kirby (+ Muse) — Approved

All recommended options below were approved before Phase **C-1**:

| ID | Decision | Options | Recommendation |
|---|---|---|---|
| **D1** | **Who creates missing student accounts from roster import?** | **5A:** Strict SoD (Registrar imports & matches; Admin provisions unmatched batch) · **5B:** Narrow `REGISTRAR` student-only batch proc | **5A (Strict SoD)** — matches current `usp_ProvisionUser` and `AUTHORIZATION.md` invariant; add `import_batches` table (`19` tables) only if you want in-app queue instead of CSV handoff. |
| **D2** | **XLSX library dependency** | **A:** Zero-dep native OOXML (`ZipArchive` + `XMLReader`/`SimpleXML`, already in PHP 8.4) · **B:** Add `openspout/openspout` | **A** if simple tabular sheets suffice (zero dependency change); **B** if styled Excel templates are desired. |
| **D3** | **Adding a quiz/output column mid-term (after drafts exist)** | **A:** Block formula edits once drafts exist (strict current rule) + explicit "Create v2 & copy drafts" helper · **B:** Allow adding items to an *unsubmitted* formula in place | **A** — keeps `definition_hash` immutable and version audit clean. |
| **D4** | **Excuse reason for `EXCUSED` items + all-excused category** | **A:** Optional short note (<=200 chars); all-excused category blocks submit · **B:** Required note · **C:** Redistribute weight across remaining categories | **A** — blocks silent weight distortion while staying low-friction. |
| **D5** | **Attendance granularity & table cap** | **A:** Summary totals on `enrollments` + `class_sections.total_class_hours` (stays **18 tables**) · **B:** Date-by-date `attendance_records` table (**19 tables**) | **A** for MVP (minimal schema delta, satisfies §7.1.3 & §7.3). |
| **D6** | **What happens at submit when attendance `>=20%` and not Dean-exempted?** | **A:** Warning callout only (instructor decides; never auto-changes grade) · **B:** Block submit until Dean exemption decided or instructor files attested note · **C:** Attested override to `5.0` (needs SEAIT clarification vs §7.3.5(1)!) | **A** for MVP (safest until SEAIT clarifies §7.1.3 vs §7.3.5(1) interaction). |
| **D7** | **Roster import name & email columns** | **A:** Require `student_number`, `display_name`, and `email` (for new accounts) · **B:** Split `last_name`, `first_name`, `middle_name` (formats to `"Last, First M."`) | **B** for alphabetical accuracy in Philippine rosters, accepting `display_name` as fallback. |
| **D8** | **Category aggregation** | **A:** `TOTAL_POINTS` only in C-1 · **B:** Ship both `TOTAL_POINTS` and `EQUAL_WEIGHT_AVERAGE` selector | **A** (less complexity; JSON field keeps `EQUAL_WEIGHT_AVERAGE` additive later). |
| **D9** | **Student viewing of item-level scores & attendance** | **A:** Config flag default **OFF** (headline grades only) · **B:** Default **ON** for `SUBMITTED`/`FINAL` entries only | **A** (safe privacy default; toggleable once SEAIT approves). |
| **D10** | **`Enter` key direction in gradebook** | **A:** Change `Enter` to move **down** (Excel-standard; `Tab` moves right) · **B:** Keep current `Enter` moves right | **A** (matches Excel muscle memory). |
| **D11** | **Persisting uploaded import spreadsheets** | **A:** Ephemeral parse + delete immediately; record SHA-256 + row summary in `audit_logs` · **B:** Retain file in `storage/app/evidence` under `EvidenceScanState` quarantine | **A** (avoids storing duplicate student PII files). |

---

## Deliverable Checklist

- Design doc saved at `docs/implementation/EXCEL_GRADEBOOK_DESIGN.md` (uncommitted, for review).
- Zero code, schema, dependency, or branch changes made (`main` clean at `693264c`).
- Human-interaction hold unchanged; synthetic data only.
- Stopped pending Kirby + Muse approval of Open Decisions D1–D11 before Phase C-1 begins.

# Step 61 — Institutional compliance reporting and audit evidence exports

## Delivered
- Organisation-scoped reporting page for obligation records and compliance exception history.
- Reporting period filters with a maximum range of 367 calendar days.
- Management summary counts for obligations, accepted/pending review records, overdue exceptions, open exceptions and resolved/accepted exceptions.
- CSV export containing record identifiers, organisation codes, obligation metadata, due dates, responsible/review actors, evidence references and exception review counts.
- Export permission gate and governance audit event recording the selected period and format.
- Private, no-store streamed CSV response; no report file is persisted on the public filesystem.

## Boundaries
- Reports include records created in the selected period, not a point-in-time reconstruction of every state transition.
- CSV includes evidence references only, never private evidence file contents.
- Export is limited to approved organisation memberships of the requesting user.
- Data is user-entered/internal platform data; no legal applicability or compliance certification is implied.
- No tests, CI or manual verification were run at the user's instruction. Treat this implementation as unverified and not production-certified.
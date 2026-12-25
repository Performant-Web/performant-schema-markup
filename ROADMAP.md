# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1, the checker, which prints nothing: `Lifecycle`, the table, the schema lab (§12), F1, F2, F3 and the Pages tab and status header of F7. Milestone 2, adding what is missing: F5 (`Output\*`), F4 (the plan and Switch on), F6 and the Settings tab. Milestone 3: WP-CLI, Copy diagnostics, the multisite suite, and the nightly runs beside the real Yoast SEO and Rank Math. Open questions 1 to 4 touch milestone 2 only; question 5 touches milestone 3.

**Then: v0.2** (SPEC §7 "v0.2: the second version", F8 to F12, and every **v0.2** row of the parity table). Written on 2026-12-25 from the **later** lines of the spec. Its issues do not wait for the v0.1 release (Mike, 2026-12-25): the planner files them once the spec is merged, and they can be taken in any order the dependencies allow.

**v0.2 build order, after the v0.1 milestones it builds on:** Milestone 4, the checker side: F11 (more article types checked, needs milestone 1), F12 (archive pages in the check, needs F3), and the reading half of F8 and F9 (`Check\Extractor` tags, `Check\Cards`, `Check\Trail`, their findings), which print nothing. Milestone 5, adding what is missing: F10 (business details, needs F6), the printing half of F8 (needs F4 and F5), then F9. Open questions 12 and 13 come first in their issues (F8 and F11); questions 6 to 11 are not scheduled.

**Next:** feedback from the first users, then the remaining **later** rows of the parity table (SPEC §15, questions 6 to 10), then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).

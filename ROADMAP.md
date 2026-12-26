# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**Now: v0.2** (the **v0.2** lines of SPEC §4, §7 to §10 and §12: F11 the whole-cart limit, F12 the category total, F13 rules per user role). v0.2 issues do not wait for a v0.1 release (Mike, 2026-12-25); the planner files them from SPEC.md once it merges.

**Build order for v0.2:** after the v0.1 milestones, in this order, each with its tests and the Must never checks it touches: (1) `Rules\RoleRules` and its Resolver hook, then `Admin\RoleFields` (F13); (2) `Rules\TotalLimits` for the cart (F11) with `Admin\TotalFields` for the cart limit fields; (3) the category totals in `TotalLimits` and the category fields (F12); (4) the calls from `AddToCart`, `CartCheck` and `StoreApiLimits`, with the classic and block specs; (5) the budget lines of §10 in `FrontendBudgetTest`. Groups of products wait for the owner's decision.

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).

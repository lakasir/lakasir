---
name: gate-after-callback-is-the-real-permission-bypass
description: AuthServiceProvider's Gate::after had a defaultAbility list returning true for update/delete/forceDelete on every user; fixing is_owner alone does not fix the bypass.
type: gotcha
---

# The gate bypass is wider than `is_owner`

`AuthServiceProvider::boot()` registered `Gate::after` that short-circuited twice:

```php
if ($user instanceof User && $user->isOwner()) { return true; }   // ownership
if (in_array($ability, $this->defaultAbility)) { return true; }   // ownership irrelevant
```

`$defaultAbility` was `viewAny, view, create, update, delete, restore,
forceDelete` — so **any** authenticated user passed every model policy's
`update`/`delete`/`forceDelete`, whatever their role.

## Why

Fixing the `user_companies.is_owner` backfill alone leaves
`can('forceDelete', $product)` returning `true`, because the after-callback
never consults the policy result or the role. Symptom (a `kasir` deleting
products) looks identical either way, so it is easy to "fix" ownership, watch
the boolean flip to `false`, and still ship the bypass.

## How to apply

- Removing `$defaultAbility` is the actual fix; ownership is the second half.
- Verify with a role carrying *only* `read product`: `update`/`delete`/
  `forceDelete` must all be `false`. A test that only checks `isOwner()` proves
  nothing.
- Regression test: `tests/Feature/Company/ProductPermissionTest.php`. Reverting
  just the provider change makes it fail on `forceDelete`.
- `App\Models\Admin` no longer exists; the `User|Admin` union in the closure
  signature was dead.

## Related

- [[company-id-column-must-come-from-a-new-migration]]
- Kanban card CARD-91.

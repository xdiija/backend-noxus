# Frontend Development Patterns (Vertical Slice)

How a resource is built end-to-end in the Vue 3 + Quasar SPA (`frontend-noxus/`).
It mirrors the [backend slice](backend-vertical-slice.md): one API service, a
list page, a form page, two routes, and a menu entry seeded by the backend.

**Reference implementations** — copy these:

| Slice | Use it for |
|-------|-----------|
| **Kennels** (`kennelsService.js`, `KennelsPage.vue`, `KennelsForm.vue`) | An org-scoped entity: server-side pagination, `form-options`, status chip, host-gated picker |
| **Animals** (`animalsService.js`, `AnimalsPage.vue`, `AnimalsForm.vue`) | Extra filters on the list, dependent selects (species → breed), nested sections |
| **Tags / AnimalSizes** (`TagsPage.vue`, `AnimalSizesPage.vue`…) | Noxus-managed global lookups: client-side pagination (see [Global lookups](#global-lookups-configurações)) |

## Layers & responsibilities

Request flow: **Page/Form → Service → `useApi` → `api` (`boot/axios`) → API**

| Layer | Location | Responsibility |
|-------|----------|----------------|
| Service | `src/services/<resource>Service.js` | Thin wrapper: pick the verbs off `useApi('<route>')`, add named calls for extra endpoints (`getFormOptions`). No logic. |
| `useApi` | `src/composables/UseApi.js` | Generic verbs: `list`, `getByID`, `post`, `update`, `changeStatus`, `destroy` + query-string builder. |
| List page | `src/pages/<Resource>Page.vue` | `ViewHeader` + `q-table` (server-paginated), search, row actions, delete confirm. |
| Form page | `src/pages/<Resource>Form.vue` | One `q-form` for create **and** edit; loads options and the record, submits `makePayload()`. |
| Router | `src/router/routes.js` | Two child routes of `MainLayout`: list and `<route>-form/:id?` (`meta.resource`). |
| Menu | backend `menus` table → `MainLayout.vue` | Sidebar is data-driven from `authService().getMenus()`. **Never hardcode it.** |

Supporting pieces:

| Piece | Exposes |
|-------|---------|
| `src/composables/usePermissions.js` | `can`, `canView`, `canCreate`, `canUpdate` |
| `src/utils/notifications.js` | `notifySuccess`, `notifyError` |
| `src/utils/dateHelper.js` | `convertToDbFormat` (DD/MM/YYYY → YYYY-MM-DD), `convertToBrFormat` |
| `src/utils/mask.js` | `cpfMask`, `cnpjMask`, `phoneMask`, `unMask` |
| `src/utils/currency.js` | `formatBRL`, `maskCurrency`, `usdToCents`… |
| `src/components/ViewHeader.vue` | Page title + optional action button (`btnTo` = route name) |
| `src/services/authService.js` | user / menus / permissions cached in `localStorage` |

## Component style

All pages and new components use **`defineComponent` with `setup()`**, returning
the bindings the template needs — not `<script setup>`. A few legacy files
(`Login.vue`, `ViewHeader.vue`) use the Options API; keep their style when
editing them. ESLint: standard + `vue3-essential`, **4-space indent**.

## Service conventions

```js
import useApi from 'src/composables/UseApi'

export default function kennelsService() {
    const { list, getByID, post, update, destroy } = useApi('kennels')

    // Extra endpoints get a named function.
    const getFormOptions = () => list('/form-options')
    const listAnimalOptions = (filter = '') => list('/animal-options', { filter })

    return { list, getByID, post, update, destroy, getFormOptions, listAnimalOptions }
}
```

- The argument to `useApi` is the **API route segment** (`'kennels'`,
  `'animal-sizes'`). The base URL comes from `boot/axios` (`/api/` proxied in dev).
- Export only the verbs the backend supports.
- `list(endPoint, params)` builds the query string; empty/null values are
  dropped and arrays become `key[]=a&key[]=b`.

## List-page conventions

- `ViewHeader` with `title`, `btnTo` (the form route name) and
  `:btnName="canCreate('<route>') ? 'Adicionar' : ''"`.
- `q-table` with a `columns` array (PT-BR labels); lookup columns read the
  nested object (`field: row => row.size?.name || '—'`); status renders as a
  `q-chip` with `row.status?.color`.
- **Server-side pagination**: `v-model:pagination` (`{ page, rowsPerPage, rowsNumber }`),
  `@request="onRequest"`, `:loading`, a debounced search bound to `:filter`;
  send `{ page, per_page, filter }` and read `data.data` + `data.meta.total`.
- Row actions in a `body-cell-actions` slot, shown with
  `v-if="canUpdate('<route>')"`; edit → `router.push({ name: '<route>Form', params: { id } })`.
- Delete: `$q.dialog({ title: 'Confirmação', …, persistent: true }).onOk(...)`,
  then `notifySuccess` and reload. Failures → `notifyError` (422 `errors` one by one).
- A failed load must notify the user (`notifyError`), not only `console.error`.

## Form-page conventions

- `isEditMode = computed(() => !!route.params.id)`; the header title and the
  back button (`btnTo: '<route>'`) come from it.
- `onMounted`: load the options first (`getFormOptions()` → `data.data.<lookup>`),
  then, in edit mode, `getByID(id)` and hydrate `form.value` field by field —
  nested lookups back to ids (`status_id: data.status?.id ?? null`), nullables
  to `null`/`''`. On create, preselect the default status (`is_default`).
- Selects: `q-select` with `option-value="id"`, `option-label="name"`,
  `emit-value`, `map-options`; optional ones `clearable`. Selects listing
  another resource use the backend's host-gated route (`listAnimalOptions`),
  with `use-input` + `@filter` for search.
- **Dates**: the API returns `DD/MM/YYYY` (`DateHelper::toBR`); bind
  `q-date mask="DD/MM/YYYY"` and send `convertToDbFormat(...)` in the payload.
- `makePayload()` returns exactly the fields the API expects (strip masks with
  `unMask`, numbers via `v-model.number`, empty optionals → `null`). Keep it
  separate from the reactive `form`.
- `onSubmit` → `update(makePayload(), form.value.id)` or `post(makePayload())`,
  then `notifySuccess` and `router.push({ name: '<route>' })`. Bind
  `:loading="saving"` on the submit button to block double submits.
- **Validation errors** (current UI pattern — one notification per field):
  ```js
  const errors = error.response?.data?.errors
  if (errors) Object.keys(errors).forEach(k => notifyError(errors[k]))
  else notifyError(error.response?.data?.message || 'Erro ao salvar!')
  ```

## Router conventions

```js
{ path: 'kennels', name: 'kennels', component: () => import('src/pages/KennelsPage.vue') },
{
    path: 'kennels-form/:id?',
    name: 'kennelsForm',
    meta: { resource: 'kennels' },
    component: () => import('src/pages/KennelsForm.vue')
},
```

- Children of the `MainLayout` route (`requiresAuth`).
- `meta.resource` = the permission name. The guard in `src/router/index.js`
  requires `canUpdate` to open the form with an id and `canCreate` without one.

## Permissions & menu

- `usePermissions()` keys are the **menu route without the leading slash**
  (`/kennels` → `'kennels'`), read from the permissions map cached at
  login / `auth/me`.
- Gate "Adicionar" with `canCreate`, edit/delete with `canUpdate`. The backend's
  `check.permissions` is the real guard.
- The menu entry is **seeded by the backend** (see the backend slice's *Menu
  seeder*): **Abrigo** for the animal lifecycle, **Financeiro** for
  donations/donors/expenses, **Configurações** only for Noxus-managed global
  lookups. Menus are cached at login, so **re-login** to see a new one.
- The axios interceptor handles **403** globally (warns and redirects to
  `home`, keeping the session). Don't notify 403 again in the page; this is
  also why selects must use host-gated options routes.

## Global lookups (Configurações)

`breeds`, `animal_sizes`, `animal_statuses`, `tags` are Noxus-managed global
data (ADR-0008) and deviate from the entity pattern:

- The list API returns a bare `{ data: [...] }` (no `meta`): use **client-side**
  `q-table` pagination — load once into `rows.value = data.data`, no
  `@request` / `rowsNumber`.
- Everyone views; only Noxus has write grants, so the same
  `canCreate`/`canUpdate` gating hides the buttons for other roles.
- No status toggle: row actions are edit + delete.
- `species` has no page — a service exporting only `list`, consumed by forms.

## Checklist — adding a new shelter resource (frontend)

1. Confirm the backend contract (routes, request fields, response shape) — it
   must exist in `backend-noxus` first.
2. `src/services/<resource>Service.js` — `useApi('<route>')`, supported verbs,
   named calls for options endpoints.
3. `src/pages/<Resource>Page.vue` — `ViewHeader`, server-paginated `q-table`,
   search, gated edit/delete, delete confirm.
4. `src/pages/<Resource>Form.vue` — options + record loading, `makePayload`,
   date conversion, `:loading` submit, error notifications.
5. Two routes in `src/router/routes.js` (list + `<route>-form/:id?` with
   `meta.resource`).
6. Menu: seeded in the backend; re-login to see it.
7. `npm run lint` and `npm run build` green; flow exercised in the browser
   (create, edit, delete, validation error, user without permission).

# Admin frontend foundation

F01 builds on the existing React, Vite, TypeScript, React Router, Tailwind CSS and shadcn/ui project. The layout uses the existing Base UI backed components and Lucide icons. Axios remains the admin HTTP client. TanStack Query is already installed for server state when real features connect. Fontsource packages supply Inter and Tajawal locally. Playwright verifies the rendered interface and production routing.

## Run locally

```powershell
Set-Location C:\Users\Orange\Projects\taqaddomi\frontend
rtk proxy npm ci
rtk proxy npm run dev -- --host localhost --port 5173 --strictPort
```

Open [the development dashboard](http://localhost:5173/admin-preview/dashboard). No backend or database is needed to inspect this route. For production hosting, configure the server to serve the frontend entry document for client routes under `/admin`.

## Layout and design system

`src/layouts/AdminLayout.tsx` contains the sticky header, breadcrumbs, collapsible desktop navigation, mobile drawer, preferences, notification link and account menu. `src/app/navigation.ts` maps sections to existing backend permissions. The preview renders the navigation catalog for design review. Navigation filtering is a presentation aid, and the server remains responsible for authorization.

Theme and language controls use the provider in `src/providers`. Only `taqaddomi.theme` and `taqaddomi.language` are persisted. System theme follows the device, and Arabic updates both document language and direction. The sidebar and drawer follow the reading direction. `src/index.css` defines surface, text, border, focus, spacing and status tokens. Lime `#58CC02` uses a dark foreground on primary controls.

Shared components cover page headings, breadcrumbs, statistics, status badges, loading, empty and error states, confirmation, tables, pagination and accessible field errors. The dashboard shows unavailable metrics and pending activity and review states. Other preview sections identify their implementation status.

Management lists follow the [F04.2 shared table/filter convention](04.2-modern-filters.md): faceted quick filters, contextual Add Filter popovers, editable chips, a compact Sort menu, a calendar for registration ranges and a footer with styled page size/range/navigation. New management lists must reuse these shared controls instead of native selects or expanded filter forms.

## Authentication and API integration

`/admin/login` and `/admin/2fa` are entry screens for F02. All protected `/admin` paths redirect to sign-in until session integration is available. The development preview is compiled out of production and makes zero admin API calls. F02 connects login, TOTP, session and permission checks. F03 connects dashboard metrics and charts.

The admin Axios instance defaults to `/api/v1/admin`. Vite proxies the default development path to Laravel at `http://localhost:8000`. Set `VITE_ADMIN_API_URL` only when a different deployment endpoint is required. Requests use credentialed cookies. CSRF tokens from the bootstrap and rotation responses stay in module memory and go in `X-CSRF-TOKEN` on writes. The client maps HTTP 401, 403, 419 and 422, plus the reauthentication error code. The existing backend returns 401 for expired and invalidated sessions, so the future authenticated route must use 401 to clear session state. See the [backend authorization guide](../../backend/auth/03-admin-authorization-security.md).

## Verification

```powershell
rtk proxy npm run build
rtk proxy npm run lint
rtk proxy npx playwright install chromium
rtk proxy npm run test:smoke
```

Playwright starts local development and production preview servers on ports 5173 and 4173. Set `F01_BROWSER_CHANNEL=msedge` in the shell to run with an installed Microsoft Edge. Screenshots are saved under the ignored `frontend/test-results` directory.

Dependency verification, TypeScript and the production build passed on Node 26.13.0. Oxlint passed with two existing Fast Refresh warnings in the shadcn/ui button and badge. Four Edge smoke tests passed. They checked desktop at 1440 px, tablet at 768 px, mobile at 390 px, sidebar and keyboard drawer behavior, theme and language changes, the production sign-in boundary, and mocked CSRF rotation and response handling. The English desktop and Arabic dark mobile screenshots were rendered and inspected. Backend code and database contents were outside this verification.

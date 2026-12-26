# Taqaddomi

### Your goals. Your journey. Your progress.

**أهدافك، رحلتك، تقدّمك.**

A social progress platform for turning personal goals into meaningful,
trackable journeys --- and sharing progress with a community.

[Overview](#overview) · [Features](#features) · [Tech
Stack](#tech-stack) · [Project Structure](#project-structure) · [Getting
Started](#getting-started) · [Demo Environment](#demo-environment) ·
[Documentation](#documentation)
:::

------------------------------------------------------------------------

## Overview

Taqaddomi is a social progress-tracking platform designed to help people
build consistency, understand their growth, and share meaningful
progress.

Instead of focusing on posts and followers alone, Taqaddomi puts
**progress first and social interaction second**. Users can create
journeys and habits, record entries, follow other people's journeys, and
build supportive communities around shared interests.

The platform uses Laravel 12 for REST APIs and server-rendered Blade MVC
Guest and User pages, with a separate React/TypeScript Admin and Super
Admin frontend. The obsolete User React runtime has been retired after
the M06 acceptance gate; approved visual references and styles are retained.
The Admin frontend provides a dedicated administration experience for managing users, content, moderation,
creators, marketplace activity, subscriptions, AI features, and system
operations.

## Product Principles

-   **Progress first, social second:** meaningful activity is centered
    around goals, habits, and progress entries.
-   **Follow journeys, not people:** discover what others are working
    toward, not just what they post.
-   **Privacy by design:** visibility, account privacy, content access,
    and moderation boundaries are treated as core product requirements.
-   **Arabic-first, globally accessible:** support for Arabic and
    English, including RTL and LTR layouts.
-   **No advertising:** the product is designed without an ad-driven
    experience.
-   **AI as an assistant:** AI capabilities are intended to support
    reflection, writing, and understanding progress.

## Features

### Progress Tracking

-   Create personal journeys and habit trackers.
-   Record progress through dated entries.
-   Support different schedules and tracking patterns.
-   Review progress history and activity.
-   Configure privacy and visibility according to supported rules.

### Social Community

-   Share standalone posts and posts linked to progress entries.
-   Comment and reply within supported discussion rules.
-   React to posts and save content.
-   Follow users and discover relevant journeys.
-   Use private messaging with privacy and eligibility controls.

### Creator & Digital Marketplace

-   Apply to become a creator.
-   Create books and other supported digital products.
-   Review product versions before publication.
-   Browse marketplace products and manage demo purchases.
-   Preserve purchase-time product and version information.

### AI Features

-   Progress analysis.
-   Writing assistance.
-   Weekly and monthly recaps.
-   Usage and configuration management through the administration area.

AI provider execution, quotas, and external integrations depend on the
configured environment and approved product policies.

### Administration

The administration interface includes:

-   Dashboard and analytics.
-   User and administrator management.
-   Categories and tags.
-   Trackers, entries, posts, and comments moderation.
-   Reports, moderation actions, and account appeals.
-   Creator applications and creator management.
-   Books, marketplace products, versions, and purchases.
-   Plans, subscriptions, and AI management.
-   Notifications, broadcasts, reminders, audit logs, security, and
    system settings.

Administrative actions are permission-aware and use additional
confirmation or reauthentication where required.

## Tech Stack

  Area                Technology
  ------------------- ---------------------------
  Backend             PHP, Laravel 12
  Frontend            Laravel Blade, Alpine.js, React (Admin), TypeScript, Vite
  Styling & UI        Scoped User CSS, Tailwind CSS and shadcn/ui (Admin)
  Database            MySQL / MariaDB
  API                 Versioned REST API
  Frontend routing    Laravel web routes (User), React Router (Admin)
  Testing             Laravel tests, Playwright
  Development tools   Composer, npm, Git

The exact package versions and scripts are maintained in the backend and
frontend package manifests.

## Project Structure

``` text
taqaddomi/
├── backend/                 # Laravel application and REST API
├── frontend/                # Admin React and retained User visual reference styles
├── docs/                    # Product, technical, admin and demo documentation
├── AGENTS.md                # Repository-wide development instructions
└── README.md
```

## Getting Started

### Prerequisites

Install the following before setting up the project:

-   PHP version compatible with the backend `composer.json`.
-   Composer.
-   Node.js and npm compatible with the frontend package configuration.
-   MySQL or MariaDB.
-   Git.

### 1. Clone the repository

``` bash
git clone https://github.com/ahmadmeshaal/taqaddomi.git
cd taqaddomi
```

### 2. Set up the backend

``` bash
cd backend
composer install
```

Create a local backend environment file using the repository's
environment example, then configure the database connection for your own
local development database.

``` bash
php artisan key:generate
php artisan migrate
```

Install and build the dedicated Blade User assets, then start Laravel:

``` bash
npm install
npm run build
php artisan serve
```

The default Laravel development address is `http://127.0.0.1:8000`,
unless your local configuration specifies another host or port.

### 3. Set up the Admin frontend

In a separate terminal:

``` bash
cd frontend
npm install
npm run dev
```

Vite prints the local Admin frontend URL after startup. Open `/admin/login`
on that origin; open `/login` on the Laravel origin for the Blade User
experience. For production, build both projects independently.

### User MVC migration status

All 24 original named User route destinations have Laravel equivalents:
20 implemented workflow/redirect destinations and four intentionally
unavailable future-feature screens (Community Feed, Messages, Insights and
Recap, Notifications). M01–M06.2 are documented; local MVC acceptance and
React runtime cleanup are complete. Live Google OAuth is deferred until
pre-production by owner approval. See the [route inventory](docs/migration/react-to-blade-inventory.md),
[migration progress](docs/migration/react-to-blade-progress.md), and
[M06 integration report](docs/migration/m06-integration-report.md).

### 4. Environment configuration

Serve User and Guest URLs on the Laravel origin and Admin URLs on the
React Admin origin. Set `APP_URL` and, if explicitly overridden,
`USER_FRONTEND_URL` to the Laravel origin (for User OAuth and recovery links).
Preserve the configured Google callback and verify it live before production.
Install FFprobe on the PHP execution host; set `JOURNEY_FFPROBE` to a stable
executable path when it is not on PATH. Do not use a temporary test binary in production.

Keep backend and frontend environment settings local. Never commit:

-   `.env` files or application keys.
-   Database passwords.
-   TOTP secrets, recovery codes, or authentication tokens.
-   Private media, database dumps, or local backups.

Do not point a local environment at a database that contains data you do
not intend to modify.

> **Important:** The commands above describe a fresh local development
> setup. For the isolated demonstration environment, follow the
> dedicated demo guide instead of reusing the development `.env` or
> database.

## Demo Environment

Taqaddomi includes a dedicated scenario-based demo data generator and a
separate persistent demo environment.

The Standard demo dataset was designed to represent a platform with
approximately six months of activity, including:

  Data                           Standard target
  ---------------------------- -----------------
  Users                                      500
  Trackers                                 1,200
  Progress entries                        18,000
  Posts                                    4,000
  Comments                                12,000
  Reactions                               25,000
  Follow relationships                     8,000
  Conversations                              300
  Messages                                 5,000
  Creators                                    30
  Creator applications                        60
  Books                                       60
  Marketplace products                       100
  Product versions                           150
  Demo purchases                             450
  Reports                                    150
  Moderation actions                          80
  Account appeals                             25
  Premium subscriptions                       80
  Synthetic AI usage records               3,000
  Notifications                            8,000

These are demonstration records, not real user activity, payments, AI
provider usage, or external message delivery.

For setup, administrator bootstrap, generation, and startup
instructions, see:

[`docs/demo/01-realistic-demo-data.md`](docs/demo/01-realistic-demo-data.md)

The demo environment uses a separate database and independent
authentication/session state. Do not run destructive demo setup commands
against the development database.

## API

The backend exposes a versioned REST API. The administration API uses
the `/api/v1/admin` prefix.

For endpoint contracts, authentication requirements, request/response
formats, and Postman examples, consult the technical documentation in
`docs/`.

Do not assume that an endpoint or external integration is available
unless it is documented and implemented in the current codebase.

## Testing

Run backend tests from the backend directory:

``` bash
php artisan test
```

Run frontend checks from the frontend directory using the scripts
defined in `frontend/package.json`. Common checks may include:

``` bash
npm run build
```

Playwright tests are available for browser-level verification where
configured.

Use isolated test databases and follow `AGENTS.md`. Avoid running tests
against development or demo data unless the specific test procedure
explicitly requires it.

## Security & Privacy

Security and privacy are core design requirements.

-   Separate user and administrator authentication boundaries.
-   Enforce role- and permission-based access control.
-   Protect private and minor-user content.
-   Use reauthentication for sensitive administrative actions where
    required.
-   Keep audit and security records privacy-conscious.
-   Keep private media in protected storage.
-   Never commit credentials, secrets, tokens, recovery codes, database
    backups, or private user data.

## Documentation

Project documentation is maintained under `docs/`, including:

-   Product definition and project requirements.
-   Backend architecture and API contracts.
-   Administration implementation guides.
-   Demo data generation and environment setup.

`AGENTS.md` contains repository-wide instructions and development
workflow requirements. Read it before making code or database changes.

## Project Status

Taqaddomi is under active development. The administration modules and
the Standard demo dataset have been implemented. User-facing product
workflows, final integration, deployment hardening, and other roadmap
items may still be in progress.

Feature availability and verification status should be checked against
the current implementation and project documentation.

## Contributing

This repository follows a feature-branch workflow.

1.  Read `AGENTS.md` and the relevant documentation.
2.  Create a focused feature branch.
3.  Keep changes scoped to the requested task.
4.  Add or update targeted tests.
5.  Update documentation when behavior or setup changes.
6.  Verify the working tree and test results before committing.

## License

No license has been specified in this repository README. All rights
remain with the project owner unless a license is added to the
repository.

# CampusBridge: Functional Documentation

This document covers every feature of CampusBridge: what it does, who can use it, the rules it follows and the code that implements it.

| | |
| --- | --- |
| Project | CampusBridge, a student engagement and opportunity platform |
| Course | CS341 Web Technologies (five-member group project) |
| Architecture | React 18 frontend (`frontend/`), plain PHP 8.2 JSON API (`backend/`), MySQL 8 |
| Repository | github.com/Tanseychuong/campus_bridge |
| Last revised | 5 December 2026 |

CampusBridge is an independent student project. It is not affiliated with, endorsed by or operated by any university. Every organization, opportunity, event and person in the sample database is fictional, and links point to the reserved `example.org` domain.

## Contents

1. [Introduction](#1-introduction)
2. [System overview](#2-system-overview)
3. [Users, roles and permissions](#3-users-roles-and-permissions)
4. [Accounts, sign-up approval and sessions](#4-accounts-sign-up-approval-and-sessions)
5. [Password reset by email](#5-password-reset-by-email)
6. [Profile](#6-profile)
7. [Discovery: home, search, lists and detail pages](#7-discovery-home-search-lists-and-detail-pages)
8. [Save, "I'm interested" and Follow](#8-save-im-interested-and-follow)
9. [Event registration (RSVP)](#9-event-registration-rsvp)
10. [Interests and explainable recommendations](#10-interests-and-explainable-recommendations)
11. [Dashboard, saved items and deadline tracking](#11-dashboard-saved-items-and-deadline-tracking)
12. [Deadline reminder emails](#12-deadline-reminder-emails)
13. [Calendar, clash detection and .ics export](#13-calendar-clash-detection-and-ics-export)
14. [Preferences and personal data](#14-preferences-and-personal-data)
15. [Campus-only events](#15-campus-only-events)
16. [Organization reps: event management](#16-organization-reps-event-management)
17. [Administrators: review queue, study materials and analytics](#17-administrators-review-queue-study-materials-and-analytics)
18. [Student resources and the IP declaration](#18-student-resources-and-the-ip-declaration)
19. [Resource review and the background scanner](#19-resource-review-and-the-background-scanner)
20. [Study rooms](#20-study-rooms)
21. [Sending email](#21-sending-email)
22. [API reference](#22-api-reference)
23. [Data model](#23-data-model)
24. [Security](#24-security)
25. [Errors and status codes](#25-errors-and-status-codes)
26. [Backend function reference](#26-backend-function-reference)
27. [Frontend reference](#27-frontend-reference)
28. [Testing](#28-testing)
29. [Known limitations](#29-known-limitations)

---

## 1. Introduction

### 1.1 Purpose

For each feature this document gives what the user can do, who may do it, the rules the server applies, the API endpoint the React app calls, and the PHP functions behind it. Chapters 26 and 27 list the backend functions and frontend components file by file, so any piece of code can be traced back to a feature.

### 1.2 The problem

Students hear about scholarships, internships, events and clubs through email, group chats, posters and social media, with no single place to look. The team's working hypotheses have not yet been tested with a survey or interviews:

| # | Hypothesis | Features that respond to it |
| --- | --- | --- |
| H1 | Opportunities are scattered across email, group chats and posters. | Unified search (7.2); one catalogue of opportunities, events and organizations |
| H2 | Students miss deadlines because they find out too late. | Deadline badges and buckets (11.3), reminder emails (12), calendar and `.ics` export (13) |
| H3 | Club events are hard to discover outside a student's friend group. | Events by day (7.4), organization directory (7.5), Follow (8) |
| H4 | Students struggle to tell which opportunities fit their interests. | Explainable recommendations (10) |
| H5 | Students find it hard to keep focused when studying alone. | Study rooms with a shared timer (20) |

### 1.3 Feature summary

| Area | Functions | Chapter |
| --- | --- | --- |
| Accounts | Student sign-up approved by a campus rep, sign in with throttling, sign out, password reset by email, profile with pictures | 4, 5, 6 |
| Discovery | Home highlights, typo-tolerant search with filters, events by day, organization directory, detail pages | 7 |
| Personal planning | Save, "I'm interested", Follow, RSVP registration, dashboard, deadline buckets, reminder emails, month calendar, clash detection, calendar export | 8, 9, 11, 12, 13 |
| Personalisation | Interest selection, rule-based recommendations that show their reasons, data reset | 10, 14 |
| Multi-campus | Events for everyone or one campus only, enforced in SQL; sign-ups approved per campus | 4, 15 |
| Organization reps | Create, edit and delete their own events (each change goes to review); review resources sent to their organization | 16, 19 |
| Administrators | Approve or reject listings with scam and quality hints; add and remove study materials; analytics charts | 17 |
| Study resources | Uploads with an intellectual-property declaration, rep review, take-down, background privacy and copyright scanner | 18, 19 |
| Study rooms | Focus rooms with a shared Pomodoro timer, scheduled classes, chat and peer-to-peer video | 20 |

---

## 2. System overview

### 2.1 Architecture

CampusBridge is two programs that talk over HTTP.

- **Frontend (`frontend/`)**: a React single-page application. It draws every page in the browser, keeps the address bar in sync with React Router and never touches the database.
- **Backend (`backend/`)**: a plain PHP JSON API with no framework. It owns every rule: accounts, roles, search, recommendations, deadlines, clash detection, validation and all SQL.

```
Browser (React app, React Router)
   │  fetch('/api/...')  + session cookie (HttpOnly) + CSRF token from memory
   ▼
Vite dev server ── forwards /api/* ──►  backend/public/index.php  →  dispatch()
                                          src/routes/*.php          (endpoints)
                                          src/*.php                 (search, recommend, deadlines, ...)
                                          src/data/*.php            (prepared SQL)  ──►  MySQL 8
Background workers (command line):  bin/scan-worker.php, bin/reminder-worker.php
```

Because the Vite proxy forwards `/api`, the browser sees one website and sends the session cookie automatically.

### 2.2 Technology stack

| Layer | Technology | Role |
| --- | --- | --- |
| User interface | React 18, React Router 7, Vite 6 | Pages, components, client-side routing, dev server and production build |
| Styling | Plain CSS (`styles/app.css`, `study-rooms/study-rooms.css`) | CSS variables for colours and spacing, Flexbox and Grid, media queries for phones |
| API | PHP 8.2, no framework | Front controller, a small router, JSON responses, all business rules |
| Database | MySQL 8 through PDO | Foreign keys, join tables, ENUM status columns, transactions, prepared statements |
| Background work | PHP command-line workers | File scanning; deadline reminder emails |
| Real-time video | WebRTC in the browser | Camera and microphone go directly between browsers; the API only relays connection messages |
| Email | Our own SMTP client (`mail.php`) or a log file | Password reset links and deadline reminders |
| Hosting (local) | Docker Compose, or AMPPS plus Node.js | Web, API, two workers, MySQL, phpMyAdmin |
| Quality | PHPUnit 11, GitHub Actions | Unit and API tests; CI builds the frontend and runs the tests |

### 2.3 The life of one request

A student types "data" into the Explore search:

1. `Explore.jsx` writes `?q=data` into the address bar, and the `useApi()` hook calls `GET /api/explore?q=data`.
2. Vite forwards the request to `backend/public/index.php`; the browser attaches the session cookie.
3. `bootstrap.php` loads the functions, sets the campus time zone (Africa/Accra), starts the session and sends the security headers.
4. `dispatch()` matches the method and path to the handler registered in `routes/catalogue.php`.
5. The handler cleans every URL value with `read_explore_filters()`, loads data with prepared SQL (`get_opportunities()`, `get_events()`, `get_organizations()`), then calls `build_search_index()` and `run_search()`.
6. Each result passes through a presenter (`present_opportunity()` and so on), which adds labels such as "5 days left" and whether the item is saved.
7. `send_json()` returns `{filters, counts, results}`, and React draws the cards.

**Design rule.** The logic lives in PHP. React shows what the API sends: dates are already in campus time, labels are already worked out and flags such as `is_saved` are already set. Each rule therefore exists in one place, and the PHP tests cover it.

---

## 3. Users, roles and permissions

Every account has one role (`users.role`) and one status (`users.status`). Students sign up themselves and start as `pending`; the other roles are set in the database. Every permission is checked on the server with `require_login()` or `require_role()`. Hiding a link in React is only a convenience.

| Role | What it adds |
| --- | --- |
| Student | Personal features: save, follow, RSVP, dashboard, calendar, preferences, resource uploads |
| Organization rep (`org_rep`) | Manage the events of one organization; review resources sent to it |
| Campus rep (`campus_rep`) | Approve or reject the students who sign up for their campus |
| Administrator (`admin`) | Review listings, decide on any sign-up, add or delete study materials, analytics |

| Function | Guest | Student | Org rep | Campus rep | Admin |
| --- | --- | --- | --- | --- | --- |
| Browse home, search, events, organizations, opportunities, About | public only | own campus | own campus | own campus | all campuses |
| Download public resources | yes | yes | yes | yes | yes |
| Create a student account | yes | – | – | – | – |
| Save, "I'm interested", Follow | sign in first | yes | yes | yes | yes |
| Register (RSVP) for an event | sign in first | yes | – | – | – |
| Dashboard, Saved, Calendar, `.ics`, Preferences, Profile | – | yes | yes | yes | yes |
| Study rooms | – | yes | yes | yes | yes |
| Upload a study resource | sign in first | yes (reviewed) | – | – | yes (published at once) |
| Download a non-public resource | – | own uploads | own organization's | – | yes |
| Create, edit, delete events | – | – | own organization | – | – |
| Publish, reject, take down resources | – | – | own organization | – | – |
| Approve or reject sign-ups | – | – | – | own campus | every campus |
| Approve or reject listings; analytics; delete resources | – | – | – | – | yes |

### 3.1 Demo accounts (sample data only)

All demo accounts use the password `CampusBridge2026!`.

| Email | Role |
| --- | --- |
| `student@example.org` | Student, Hillside Campus |
| `riverside@example.org` | Student, Riverside Campus |
| `pending@example.org` | Student waiting for approval (cannot sign in yet) |
| `rep@example.org` | Rep for Code & Circuits Society (organization 1, Hillside) |
| `rep2@example.org` … `rep16@example.org` | Reps for organizations 2 to 16 (for example `rep9` = Open Design Studio, Riverside) |
| `campus@example.org` | Campus rep, Hillside |
| `campus2@example.org` | Campus rep, Riverside |
| `admin@example.org` | Administrator |

---

## 4. Accounts, sign-up approval and sessions

### 4.1 Session check on start-up (everyone)

When the app starts, `SessionProvider` calls `GET /api/session` and then `GET /api/meta`. The first returns the signed-in user (or `null`) and the CSRF token. The second returns the fixed lists the forms need: interests, categories, campuses, location modes, IP ownership options, licences, accepted file types and the recommendation rules. If loading fails, the app shows "CampusBridge is not available".

- **API:** `GET /api/session`, `GET /api/meta`
- **Backend:** `current_user()`, `present_user()`, `csrf_token()`, `get_campuses()`
- **Frontend:** `SessionProvider`, `setCsrfToken()`, `App`

`present_user()` exposes the id, name, email, role, campus, organization and picture addresses. It never sends the password hash.

### 4.2 Create a student account (guests)

The Register page asks for name, email, campus, password and the password again. New accounts are always students and start with status `pending`. The student is **not** signed in; they see "Thanks for signing up! A campus representative for *campus* will check your account. You can sign in as soon as it is approved."

| Field | Rule | Message |
| --- | --- | --- |
| Name | 2–80 characters | Enter your name (2–80 characters). |
| Email | Valid address (`FILTER_VALIDATE_EMAIL`) | Enter a valid email address. |
| Email | Not already registered | An account with this email already exists. Try signing in. |
| Password | 10–72 characters (bcrypt uses only 72 bytes) | Use at least 10 characters for your password. |
| Repeat password | Equals the password | The two passwords do not match. |
| Campus | A campus in the database | Choose your campus. |

Errors come back as `422` with one message per field. React marks each field with `aria-invalid`, links the message with `aria-describedby` and moves focus to the first invalid field (`useFocusFirstError()`).

- **API:** `POST /api/register` → `201`; `409` if already signed in
- **Backend:** `validate_registration()`, `name_error()`, `new_password_errors()`, `find_user_by_email()`, `create_student_account()` (bcrypt through `password_hash()`, email stored in lower case)
- **Frontend:** `Register` in `pages/Account.jsx`

### 4.3 Sign-up approval (campus reps and admins)

The Approvals page lists the sign-ups of the reviewer's campus (every campus for an admin), with name, email, campus, sign-up time and status.

- **Approve** sets the status to `active`; the student can now sign in.
- **Reject** needs a reason of at least 5 characters. The student sees it when they try to sign in.
- An approved student can still be rejected later, for example a fake account. Their session ends on the next request, because `current_user()` ignores accounts that are not `active`.
- A campus rep's queries always include their own campus id. Changing the id in a request can never reach another campus's students: a student from another campus answers `404`.
- Each decision records the reviewer and the time, shown later on the student's profile ("Approved 24 Nov 2026 by …").

- **API:** `GET /api/approvals`, `POST /api/approvals/{id}` `{decision, note}`
- **Backend:** `approval_reviewer()`, `get_signups_for_review()`, `set_account_status()`, `present_signup()`
- **Frontend:** `Approvals` in `pages/Approvals.jsx`

### 4.4 Sign in (guests)

On success the API returns the user, a CSRF token and "Welcome back, *name*!". React sends the user back to the page they wanted (`?return=`), or to the dashboard.

- **Neutral error.** A wrong email and a wrong password give the same message, "That email and password do not match an account.", so nobody can find out which emails are registered.
- **Status check after the password.** A `pending` or `rejected` account gets `403` with an explanation (including the rejection reason). This message only appears once the password has matched, so it reveals nothing to someone guessing.
- **Throttling.** After 5 failed attempts in a browser session, sign-in is locked for 30 seconds (`429`).
- **Session fixation.** `log_in()` calls `session_regenerate_id(true)` before storing the user id.
- **Safe return.** `safeReturnPath()` accepts only local paths such as `/events/3`; `https://evil.example`, `//evil.example` and paths with backslashes fall back to `/dashboard`.

- **API:** `POST /api/login` → `200`; `403` not approved; `422` wrong details; `429` locked
- **Backend:** `attempt_login()` (`password_verify()`), `account_status_message()`, `log_in()`, `present_user()`
- **Frontend:** `Login`, `safeReturnPath()`, `applySession()`, `notify()`

### 4.5 Sign out (signed-in users)

The Sign out button sends a POST with the CSRF token. The session is cleared, a new session id is issued and the API returns a fresh CSRF token. A GET to the same address answers `405`, so another website cannot sign a user out with a link or an image.

- **API:** `POST /api/logout`
- **Backend:** `log_out()`, `csrf_token()`

### 4.6 Pages that need sign-in

Personal and role-specific endpoints answer `401` to guests. React's `ErrorView` then redirects to `/login?return=<current page>` with "Please sign in to continue.". A signed-in user without the right role gets `403` and a "Not allowed" page. A guest who presses Save, Follow or "I'm interested" is sent to sign in first and brought back afterwards.

---

## 5. Password reset by email

Reset works in two steps.

1. **Forgot password** (`/forgot-password`). The user types their email. If an active account exists, the server creates a token of 32 random bytes (64 hex characters), stores only its SHA-256 hash in `password_resets` with an expiry 60 minutes ahead, and emails a link to `/reset-password?token=…`.
2. **Reset** (`/reset-password`). The user types a new password twice. The server checks the password rules first, so a typo does not use up the link, then looks the link up by the hash of the token.

Rules:

- The forgot-password answer is **always the same** ("If an account exists for that email, we have sent a link…"), whether or not the account exists, and even if sending fails.
- Asking again within one minute sends nothing new.
- A link works once. `use_password_reset()` marks it used with `UPDATE … WHERE used_at IS NULL`, so of two simultaneous requests only one wins.
- After a successful reset, every other link of that user is deleted.
- Only `active` accounts can reset, because only they can sign in.
- Storing the hash instead of the token means someone who reads the database still cannot build a working link, the same idea as hashing passwords.

- **API:** `POST /api/password/forgot` `{email}`, `POST /api/password/reset` `{token, password, password_confirm}`
- **Backend:** `routes/password.php`, `create_password_reset()`, `password_reset_sent_recently()`, `find_valid_password_reset()`, `use_password_reset()`, `delete_password_resets()`, `update_user_password()`, `password_reset_email()`, `send_mail()`
- **Frontend:** `ForgotPassword`, `ResetPassword` in `pages/PasswordReset.jsx`

---

## 6. Profile

The Profile page (`/profile`) works for every role and shows:

- **Account details:** name, email, role, campus, organization, member since, and for approved students who approved them and when.
- **Activity counts:** saved opportunities, events marked "I'm interested", organizations followed and resources shared, each linking to its page.
- **Interests, followed organizations and uploads.**
- **A role shortcut** with a count of what is waiting: an org rep sees resources waiting for review, a campus rep sees sign-ups waiting, an admin sees listings waiting.

The user can change:

| What | Rule |
| --- | --- |
| Name | 2–80 characters. Email and role cannot be changed by the user. |
| Password | Needs the current password, then the usual rules (10–72 characters, typed twice). The session id is renewed afterwards. |
| Profile picture and cover picture | PNG, JPEG or WebP, at most 5 MB. The type is detected from the content (`finfo`) and the file must open as an image (`getimagesize`). |

Pictures are stored outside the web root under a random name. They are served only to their owner through `GET /api/profile/avatar` and `/api/profile/cover` with `nosniff`. The address carries the file name (`?v=…`), so the browser fetches the new picture after a change. Uploading a new picture deletes the old file; removing one shows the initials or plain colour again.

- **API:** `GET /api/profile`, `PUT /api/profile` `{name}`, `PUT /api/profile/password`, `GET|POST|DELETE /api/profile/avatar` and `/api/profile/cover`
- **Backend:** `get_account_details()`, `update_user_name()`, `update_user_password()`, `check_profile_image()`, `save_profile_image()`, `remove_profile_image()`
- **Frontend:** `Profile` in `pages/Profile.jsx`

---

## 7. Discovery: home, search, lists and detail pages

### 7.1 Home page (everyone)

The landing page combines a search box with live highlights:

- **Closing soon:** the 3 open opportunities with the nearest deadline.
- **Totals:** open opportunities, upcoming events and student organizations.
- **Deadlines coming up:** the next 3 opportunities after those, as cards with a Save button.
- **This week on campus:** up to 3 events that have not ended and start within 7 days.
- Buttons to personalise the feed (Preferences when signed in, Register for guests) and to browse opportunities.

Submitting the search box opens Explore with the query (`/explore?q=…`).

- **API:** `GET /api/home`
- **Backend:** `get_opportunities()`, `is_closed()`, `compare_deadlines()`, `get_events()`, `days_until()`, `get_organizations()`, presenters
- **Frontend:** `Home`, `OpportunityCard`, `EventCard`

### 7.2 Unified search: Explore (everyone)

One search box covers opportunities, events and organizations. Every setting lives in the address bar (for example `/explore?q=data&type=event&interest=research`), so a search can be bookmarked or shared, and Back and Refresh keep it. Closed opportunities and ended events are never shown.

| Control | Values | Notes |
| --- | --- | --- |
| Type tabs | All · Opportunities · Events · Organizations | Each tab shows its number of matches; changing tab clears category and location |
| Sort | Best match · Soonest deadline/date · Newest | Default: Best match |
| Category | Categories of the chosen type | Only when a type is chosen |
| Location | On campus · In person (off campus) · Remote · Hybrid | Opportunities only |
| Deadline or date | Any time · Within 7 days · Within 30 days | Items without a date are left out when set; hidden for organizations |
| Interests | Any of the 10 interests | An item passes if it shares at least one chosen interest |
| Clear filters | – | Resets interests, category, date and location; keeps the query and type |

Filters apply at once. `read_explore_filters()` re-checks every value on the server: an unknown type, sort or date range falls back to the default, so a URL such as `?type=<script>&sort=drop` still works safely.

**How results are scored (`search.php`)**

1. **Normalise** (`normalize_text()`): lower case, remove accents (including the Ghanaian letters ɛ and ɔ), turn punctuation into spaces.
2. **Tokenise** (`tokenize()`): split into words, dropping single letters and stop words such as "the", "and", "for".
3. **Match** each typed word (`match_quality()`) against four fields and keep the best weight × quality:

   | Field | Content | Weight |
   | --- | --- | --- |
   | title | Title or organization name | ×3 |
   | subtitle | Provider, organization name or short name | ×2 |
   | tags | Category label and interest labels | ×2 |
   | body | Summary, description, place, venue, activities | ×1 |

   Match quality: exact word 1.0; start of a word 0.7 (typed word of at least 2 letters); one-letter typo 0.4 (typed word of at least 4 letters, checked by `within_one_edit()` using `levenshtein()`). "scholarshp" therefore still finds "scholarship".
4. Every typed word must match somewhere, otherwise the item scores 0 and is dropped.
5. **Phrase bonus:** +3 when a multi-word query appears whole in the title.
6. **Sort** (`compare_search_results()`): Best match = score, then date, then title. Soonest = date, then title, undated last. Newest = publication date, then soonest.

- **API:** `GET /api/explore?q=&type=&category=&mode=&within=&sort=&interest[]=` → `{filters, active_filter_count, counts, results}`
- **Backend:** `read_explore_filters()`, `build_search_index()`, `run_search()`, `passes_filters()`, `score_document()`, `count_active_filters()`
- **Frontend:** `Explore`, `apiQuery()` (turns `interest` into `interest[]` for PHP), `ItemCard`

### 7.3 Opportunity page (everyone)

Shows category, deadline badge, title, provider (linked to its organization when there is one), description and eligibility as a checklist. The side card gives the full deadline in Accra time (or "Rolling, no fixed deadline"), the location and interests, an **Apply on official site** button and Save. A closed opportunity shows a warning and no Apply button. Up to 3 similar opportunities (same category or a shared interest, still open, soonest first) appear below.

- Only published opportunities can be opened; pending, rejected and missing ones answer `404`.
- The Apply link is sent only when the source URL starts with `https://`. It opens in a new tab with `rel="noopener noreferrer"`.
- If eligibility is empty, the page says so and advises checking the official source.

- **API:** `GET /api/opportunities/{id}` → `{opportunity, similar}`
- **Backend:** `find_opportunity()`, `present_opportunity()`, `compare_deadlines()`
- **Frontend:** `OpportunityPage` in `pages/Details.jsx`

### 7.4 Events list and event page (everyone)

**Events list:** upcoming events grouped by the day they start, with headings such as "Today · Wednesday 18 November". Category tabs (Academic, Career, Social, Tech, Arts, Sports, Wellness, Community) filter the list; an unknown category shows everything. Campus-only events carry a "Campus only" tag.

**Event page:** category and interest badges, title, organization link, description, and a side card with the time range (Accra time), venue, capacity, who it is open to, registration type, contact and the "I'm interested" button. For RSVP events a student also sees the registration button (chapter 9). Ended events show a warning and no buttons. Up to 3 more upcoming events from the same organization are listed.

- **API:** `GET /api/events?category=` → `{category, days[]}`; `GET /api/events/{id}` → `{event, organization, more}`
- **Backend:** `get_events()`, `find_event()`, `day_key()`, `calendar_days_between()`, `format_event_range()`
- **Frontend:** `Events` (`pages/Lists.jsx`), `EventPage` (`pages/Details.jsx`)

### 7.5 Organization directory and organization page (everyone)

**Directory:** all organizations A–Z as cards (coloured monogram, name, category, campus, summary, Follow), with tabs for the 8 organization categories and a result count.

**Organization page:** monogram, category, campus and Follow; "About" and "What we do"; upcoming events; open opportunities; and a side card with how to join, meetings, member count, founding year, contact email and interests.

Organizations are shown as coloured monograms, never real logos. The colour is accepted only in the exact `#rrggbb` form; anything else becomes grey.

- **API:** `GET /api/organizations?category=`, `GET /api/organizations/{id}`
- **Backend:** `get_organizations()`, `find_organization()`, `present_organization()`
- **Frontend:** `Organizations`, `OrganizationPage`, `OrganizationCard`, `OrgAvatar`

### 7.6 About page (everyone)

Explains the problem, the approach, the full recommendation scoring table (read from `/api/meta`, so it always matches the code), the privacy rules and the independent-project notice. Links such as `/about#privacy` scroll to the right section.

---

## 8. Save, "I'm interested" and Follow

One button component handles all three actions. Pressing it again undoes the action.

| Kind | Button (off → on) | Table | Messages |
| --- | --- | --- | --- |
| opportunity | Save → Saved | `saved_opportunities` | "Saved: …" / "Removed from saved items: …" |
| event | I'm interested → Interested | `saved_events` | "Added to your calendar: …" / "Removed from your calendar: …" |
| organization | Follow → Following | `follows` | "Following: …" / "Unfollowed: …" |

1. `ToggleButton` sends `POST /api/toggle` with `{kind, id}` and the CSRF header. Guests are sent to sign in instead.
2. The API checks the kind and id, then checks that the item exists and is visible to this user (`find_opportunity()`, `find_event()` or `find_organization()`). A campus-only event from another campus answers `404` and cannot be saved.
3. `toggle_link()` deletes the row if it exists, otherwise inserts it, and reports the new state. The join table's primary key (user id + item id) makes double saves impossible.
4. The button updates `aria-pressed` and its label, and the message appears at the top of the page.

"I'm interested" is a calendar bookmark, not a place at the event. Booking a place is the separate RSVP feature in chapter 9.

- **API:** `POST /api/toggle` → `{kind, id, is_on, message}`; `400` unknown kind or id, `401` guest, `404` not found
- **Backend:** `toggle_link()`, the finder functions
- **Frontend:** `ToggleButton` (`components/cards.jsx`)

---

## 9. Event registration (RSVP)

Events whose registration type is **RSVP required** can be booked by students. Events with open entry need no booking.

| Action | Rule | Answer |
| --- | --- | --- |
| Register | Student only; event visible to them; registration type `rsvp`; event not ended | "You have successfully registered for …" |
| Register when full | Registrations already equal the capacity | `409` "Sorry, this event is full." |
| Register again | Already registered | Succeeds without a second row |
| Cancel | Removes the registration | "Your registration has been cancelled." |

**Capacity under load.** `register_for_event()` runs in a transaction and reads the event row with `SELECT … FOR UPDATE`. Two students pressing Register for the last place at the same moment are therefore handled one after the other, and the second one sees the event as full. An event with no capacity has no limit.

The event card and page show whether the student is registered (`is_registered`), and the answer includes the new registration count.

- **API:** `POST /api/events/{id}/register`, `DELETE /api/events/{id}/register` → `{is_registered, registered_count, message}`
- **Backend:** `register_for_event()`, `cancel_event_registration()`, `has_event_registration()`, `count_event_registrations()` (`data/events.php`)
- **Frontend:** `EventPage` in `pages/Details.jsx`

---

## 10. Interests and explainable recommendations

Students choose from 10 interests: Computer Science, Engineering, Entrepreneurship, Research, Business, Social Impact, Sustainability, Arts & Culture, Leadership, Health & Wellbeing. Recommendations follow simple published rules, not machine learning, and every card shows why it was chosen.

### 10.1 Scoring rules (`score_item()`, `RECOMMENDATION_POINTS`)

| Rule | Reason shown | Points |
| --- | --- | --- |
| Each interest shared with the student (at most 3 count) | Matches your interests: Research, … | +3 each |
| Posted by an organization the student follows | From *organization*, which you follow | +2 |
| Same category as items the student already saved | Similar to *n* items you saved | +1 |
| Opportunity deadline 3–14 days away | Deadline in *n* days: a good time to apply | +2 |
| Opportunity deadline 0–2 days away | Closes today / tomorrow / in 2 days: act fast | +1 |
| Opportunity deadline 15–30 days away | Deadline in *n* days | +1 |
| Event starts within 7 days | Happening today / tomorrow / in *n* days | +2 |
| Event starts in 8–14 days | Happening in *n* days | +1 |
| Opportunity has no eligibility information | Eligibility details are missing | −1 |

### 10.2 Selection (`recommend()`)

1. **Candidates:** published opportunities still open and published events not yet ended, minus anything already saved.
2. **Score** each candidate with the rules above.
3. **Relevance:** keep items with a positive score that match at least one interest or come from a followed organization, so an urgent but irrelevant item never appears.
4. **Sort** by score, then the sooner date, then title A–Z. The same data always gives the same order.
5. **Limit:** 6 on the dashboard, 3 in the Preferences preview.

### 10.3 How it appears

Each `RecommendationCard` shows the category, title, provider or organization, the main reason, and an expandable "why" box listing every reason with its points and the total. A typical example:

| Reason | Points |
| --- | --- |
| Matches your interests: Computer Science, Research | +6 |
| Deadline in 9 days: a good time to apply | +2 |
| **Score** | **8** |

- **API:** part of `/api/dashboard` and `/api/preferences`
- **Backend:** `recommend()`, `score_item()`, `interest_labels()`, `present_recommendation()`
- **Frontend:** `RecommendationCard`, `InterestsForm`, `InterestChips`

---

## 11. Dashboard, saved items and deadline tracking

### 11.1 Dashboard (signed-in users)

- **Get started:** shown while the student has no interests; pick interests and the dashboard reloads with recommendations.
- **Summary tiles:** saved opportunities; deadlines in 7 days; events in the calendar; schedule clashes. Tiles above zero for deadlines and clashes are highlighted, and each tile links to Saved or Calendar.
- **Recommended for you:** up to 6 cards, or a message explaining why there are none.
- **Your upcoming deadlines:** the 5 nearest open deadlines among saved opportunities.
- **Coming up in your calendar:** the next 5 saved events, each with a warning if it clashes with another.
- **Organizations you follow:** chips linking to each organization.

- **API:** `GET /api/dashboard`
- **Backend:** `get_student_profile()`, `recommend()`, `find_clashes()`, `clashing_event_ids()`
- **Frontend:** `Dashboard` in `pages/Student.jsx`

### 11.2 Saved & deadlines page (signed-in users)

Saved opportunities grouped by urgency, each with its badge and a Saved button to remove it, followed by the events the student is interested in. **Export to calendar (.ics)** downloads everything (chapter 13).

- **API:** `GET /api/saved` → `{deadline_groups[], events[]}`
- **Backend:** `group_by_deadline()`, `DEADLINE_BUCKET_LABELS`
- **Frontend:** `Saved`

### 11.3 Deadline buckets and labels (`deadlines.php`)

Days are counted as calendar days in Accra time: Monday 23:00 to Tuesday 01:00 is 1 day, even though only two hours pass.

| Bucket | When | Group heading | Badge | Tone |
| --- | --- | --- | --- | --- |
| today | Closes today | Due today | Closes today | urgent |
| this-week | 1–7 days | Due in the next 7 days | Closes tomorrow / *n* days left | urgent |
| next-two-weeks | 8–14 days | Due in 8–14 days | *n* days left | amber |
| later | 15+ days | Due later | *n* days left | grey |
| rolling | No deadline | Rolling / no fixed deadline | Rolling deadline | grey |
| closed | Passed | Closed | Closed | grey |

Everywhere deadlines are listed, `compare_deadlines()` sorts soonest first and rolling deadlines last.

---

## 12. Deadline reminder emails

A background worker emails students whose saved opportunities are about to close.

| Stage | Sent when |
| --- | --- |
| `three-days` | The deadline is 2 or 3 calendar days away |
| `one-day` | The deadline is today or tomorrow |

So a student gets at most two reminders per saved opportunity.

1. `get_reminder_candidates()` selects saved, published opportunities of active students whose deadline falls in the next 4 days.
2. `send_due_reminders()` works out the stage from the days left (`reminder_stage()`) and skips anything already in `reminder_log`.
3. Reminders are grouped **by student**: several closing deadlines go into one email (`deadline_reminder_email()`), with the deadline label, date, time and a link for each.
4. A reminder is recorded in `reminder_log` only **after** the email was accepted. A failed send is simply tried again on the next run.

The stage depends only on how many days are left, and `reminder_log` remembers what was sent. The worker can therefore run hourly, daily or miss a day and still send each reminder exactly once.

```
php bin/reminder-worker.php --once   # check now, send what is due, stop
php bin/reminder-worker.php          # keep running, check once an hour
```

With Docker it runs as the `reminders` service. On AMPPS it can be run by hand or from Windows Task Scheduler. It refuses to run from the web (`404` when not on the command line).

- **Backend:** `bin/reminder-worker.php`, `reminders.php`, `data/reminders.php`, `emails.php`

---

## 13. Calendar, clash detection and .ics export

### 13.1 Month calendar (signed-in users)

Shows saved events and saved deadlines in a month grid and an agenda list, in Accra time (GMT).

- **Month:** `/calendar?month=2026-12`; anything not in `yyyy-mm` form falls back to the current month. Arrow buttons move one month.
- **Grid:** weeks start on Monday. Each day shows up to 3 entries in different colours (deadline, event, clashing event) and "+*n* more". Today is highlighted. The grid is hidden from screen readers because the agenda carries the same information.
- **Agenda:** every day with entries, in time order, each linked to its event or opportunity, with a clash warning where relevant.
- **Clash notice:** lists each overlapping pair, for example "Pitch Clinic (17:00–18:30) overlaps Paper Reading Group (18:00–19:30) on Thu 26 Nov."

- **API:** `GET /api/calendar?month=` → `{month, title, previous, next, has_anything, clashes[], weeks[][], agenda[]}`
- **Backend:** `day_key()`, `format_event_range()`, `find_clashes()`, `clashing_event_ids()`
- **Frontend:** `Calendar`

### 13.2 Clash detection (`schedule.php`)

Two events overlap when `A.start < B.end` and `B.start < A.end` (`events_overlap()`). Back-to-back events, where one ends at 18:00 and the next starts at 18:00, do not clash.

`find_clashes()` uses a sweep line. Events are sorted by start time and walked in order while keeping a list of events still running. Before adding an event, running events that have already ended are dropped; the new event clashes with every event still in the list. `clashing_event_ids()` returns the ids involved in any clash.

The clash notice counts only upcoming saved events. The markers on the grid consider all saved events, so past clashes are still visible in earlier months.

### 13.3 Calendar export (signed-in users)

**Export** downloads `campusbridge.ics`, which Outlook, Google Calendar and Apple Calendar can import. `build_ics_calendar()` writes an iCalendar file (RFC 5545):

- One `VEVENT` per saved event with exact UTC times (`DTSTART:20261120T183000Z`).
- One all-day `VEVENT` per saved deadline (`DTSTART;VALUE=DATE:…`).
- Special characters are escaped (`ics_escape()`), and long lines are folded at 75 bytes without splitting multi-byte characters (`ics_fold_line()`).

- **API:** `GET /api/calendar.ics` → `text/calendar` attachment
- **Backend:** `build_ics_calendar()`, `ics_escape()`, `ics_utc_time()`, `ics_fold_line()`

---

## 14. Preferences and personal data

### 14.1 Preferences page (signed-in users)

- **Your interests:** checkboxes for the 10 interests. Save replaces the stored set; unknown values are ignored.
- **Organizations you follow:** each with a Following button to unfollow.
- **Your top recommendations:** a live preview of the top 3 with score and main reason.
- **Your data:** what is stored, and **Reset my data**.

- **API:** `GET /api/preferences`; `PUT /api/preferences/interests` `{interests: [...]}`; `POST /api/preferences/reset`
- **Backend:** `set_user_interests()` (in a transaction), `replace_interests()`, `reset_student_data()`
- **Frontend:** `Preferences`, `InterestsForm`

### 14.2 What is stored and what "Reset my data" removes

| Data | Where | Removed by reset? |
| --- | --- | --- |
| Name, email, campus, role, status | `users` | No (the account stays) |
| Password (bcrypt hash only) | `users.password_hash` | No |
| Profile and cover pictures | `users.avatar_name`, `users.cover_name` + files | No (removed on the Profile page) |
| Interests | `user_interests` | Yes |
| Saved opportunities | `saved_opportunities` | Yes |
| Events marked "I'm interested" | `saved_events` | Yes |
| Followed organizations | `follows` | Yes |

Reset asks for confirmation first: "Delete all your interests, saved items and follows? This cannot be undone."

---

## 15. Campus-only events

CampusBridge serves several campuses, and every organization and student belongs to one. A rep creating an event chooses **Everyone (all campuses)** or **Only campus students**.

| Viewer | Events they can see |
| --- | --- |
| Guest | Public events only |
| Signed-in user with a campus | Public events + campus-only events of their own campus |
| Administrator | Everything |

`event_visibility_condition()` adds the rule to every published-event query (`get_events()`, `find_event()`). Hidden events therefore never leave the database: they do not appear in lists, search, recommendations or the home page; opening one directly answers `404`; and it cannot be saved or booked.

In the sample data, *Inter-Year Football Tournament* is visible to the Hillside student but not to the Riverside student or to guests.

---

## 16. Organization reps: event management

### 16.1 Manage page

Shows the rep's organization, a **Create event** button, the organization's events in every status, and the resources sent to the organization (chapter 19). Each event shows its time, a status badge (Pending review, Published, Rejected), the reviewer's note when rejected, and Edit / Delete. Delete asks for confirmation. A rep not linked to an organization receives `403`.

- **API:** `GET /api/manage` → `{organization, events, resources, pending_count}`
- **Backend:** `rep_and_organization()`, `get_events_for_organization()`, `get_resources_for_organization()`
- **Frontend:** `Manage`

### 16.2 Create and edit events

The form has title, category, venue, summary, description, date, start and end time, capacity, registration (open entry or RSVP), visibility and interest tags. A new form starts one week ahead, 18:00–19:30, category Tech, open entry, public.

- A new event is saved as `pending` and stays hidden until an administrator approves it.
- Editing an event sets it back to `pending` and clears the review note.
- The event and its interest tags are saved in one transaction; if anything fails, nothing is saved.
- The organization's contact email is copied into the event.

| Field | Rule |
| --- | --- |
| Title | 5–120 characters |
| Category | One of the 8 event categories |
| Summary | 10–220 characters |
| Description | 20–3000 characters |
| Venue | 2–120 characters |
| Date | A real date (`yyyy-mm-dd`); the event must start in the future |
| Start / end time | `HH:MM`, 24-hour; end after start |
| Capacity | Empty (no limit) or a whole number 1–5000 |
| Registration | `open` or `rsvp` |
| Visibility | `public` or `campus` |
| Interest tags | At least one, all known interests |

**Ownership.** `find_event_for_organization()` finds an event only when both the event id and the rep's organization id match (`WHERE events.id = ? AND events.organization_id = ?`). A rep who tries to open, edit or delete another organization's event gets `404`. Deleting an event removes its tags, saved-event rows and registrations through `ON DELETE CASCADE`.

- **API:** `GET /api/manage/events/new`, `GET /api/manage/events/{id}`, `POST /api/manage/events` (`201`), `PUT /api/manage/events/{id}`, `DELETE /api/manage/events/{id}`
- **Backend:** `event_form_input()`, `validate_event_form()`, `event_form_times()`, `create_event()`, `update_event()`, `delete_event()`
- **Frontend:** `ManageEvent`, `EventForm`

---

## 17. Administrators: review queue, study materials and analytics

### 17.1 Review queue

Every pending opportunity and event appears in one queue with its type, title, provider or organization, deadline or time, summary, automated hints, a note field and Approve / Reject.

- **Approve** publishes the item immediately.
- **Reject** needs a note of at least 5 characters (`422` otherwise); the rep sees it on the Manage page.
- The hints never decide anything; they point the reviewer at common problems.

| Check (`moderation_flags()`) | Severity | Message |
| --- | --- | --- |
| Mentions pay, payment, fee, deposit or "send money" | Critical | Mentions payment or fees, a common sign of scams targeting students |
| Provider contains "unknown", "unverified" or "anonymous" | Critical | Provider cannot be verified |
| Opportunity with empty eligibility | Warning | No eligibility information |
| Deadline or start less than 3 days away | Warning | Students may not have time to act |

A dashboard tile also shows how many student sign-ups on all campuses are still waiting for a campus rep, linking to Approvals.

- **API:** `GET /api/admin`; `POST /api/admin/review` `{type, id, decision, note}`
- **Backend:** `moderation_flags()`, `set_opportunity_status()`, `set_event_status()`
- **Frontend:** `Admin`, `QueueItem`

### 17.2 Study materials

The admin page lists every resource on the platform, in any status, with its scan result and, where it applies, a **Potential rule breach** warning (chapter 19).

- **Add:** an admin uses the same upload form as students and may file it under any organization. The upload is **published at once**, and the background scanner still checks it.
- **Delete:** removes the resource for good, both the database row and the file. If the resource might come back, the rep's Take down is the right choice instead.

- **API:** `POST /api/resources` (as admin), `DELETE /api/admin/resources/{id}`
- **Backend:** `get_all_resources()`, `delete_resource()`, `create_resource(…, $publish)`

### 17.3 Content analytics

Calculated from the content in the database. With the sample data they describe fictional content, not real usage.

| Chart | What it counts | Function |
| --- | --- | --- |
| Open opportunities by category | Published, not closed; every category including zero; largest first | `count_by_category()` |
| Upcoming events by category | Published, not ended; same method | `count_by_category()` |
| Application deadlines per week | Deadlines in each of the next 8 weeks ("w/c 18 Nov") | `deadlines_per_week()` |
| Accounts by role | Users per role (table) | SQL `GROUP BY role` |

`BarChart` draws the charts as SVG. Each has a text description for screen readers and a "View as table" option with the exact numbers.

---

## 18. Student resources and the IP declaration

### 18.1 Resources page (everyone)

Lists public resources as cards: file type and size, title, uploader and organization, description, licence and **Download**. Signed-in students also see **Your uploads** with each upload's status (Waiting for review, Public, Taken down, Not accepted) and the rep's note.

- **API:** `GET /api/resources` → `{resources, my_uploads, can_share}`
- **Backend:** `get_published_resources()`, `get_resources_by_uploader()`, `present_resource()`
- **Frontend:** `Resources`, `ResourceCard`

### 18.2 Share a resource (students)

The student gives a title and description, chooses the reviewing organization (grouped by campus; only organizations with a rep are offered), picks the file and signs the intellectual-property declaration:

- **Who created it:** all of it myself · with other people, who agree to share it · it includes material by others that I have permission to use.
- **Co-authors or sources:** required unless sole author.
- **Licence:** All rights reserved · CC BY · CC BY-NC · CC BY-SA.
- **Three confirmations:** own work or right to share, no copyright infringement; no exam papers, answer keys, confidential material or other people's personal data; the rep may refuse or take it down, and the student keeps ownership.
- **Typed full name** as a signature; the time of signing is recorded.

The resource stays private (`pending`) and is queued for the scanner. The student sees "*Title* was sent to *organization* for review."

| Field | Rule |
| --- | --- |
| Title | 5–120 characters |
| Description | 10–300 characters |
| Organization | One with a rep (any organization for admins) |
| Ownership | One of the three options |
| Credits | At least 3 characters unless sole author; at most 400 |
| Licence | One of the four |
| Declaration | All three boxes ticked |
| Signature | 2–80 characters |
| File | Present, not empty, at most 10 MB; PDF, DOCX, PPTX, XLSX, TXT, MD, PNG, JPG/JPEG or ZIP; the type detected from the content (`finfo`) must match the extension |

A request larger than PHP's upload limit empties the form; the API detects this and answers `413` "That file is too large. The maximum is 10 MB."

- **API:** `GET /api/resources/options`; `POST /api/resources` (multipart, `201`)
- **Backend:** `get_reviewing_organizations()`, `validate_resource_form()`, `check_uploaded_file()`, `create_resource()`
- **Frontend:** `ResourceUpload`, `UploadForm`

### 18.3 Storage and download rules

- Files are saved outside the web root (`backend/storage/uploads/`) under a random 32-character name, so their address cannot be guessed. The original name is cleaned and used only for the download.
- If saving the database row fails, the stored file is deleted again.
- Downloads always go through `GET /api/resources/{id}/download`, which sends the file as an attachment with `Cache-Control: private, no-store`. An uploaded HTML or SVG file is never displayed inside the site, so it cannot run as part of CampusBridge.

| Status | Who may download (`can_download_resource()`) |
| --- | --- |
| published | Anyone |
| pending, hidden, rejected | The uploader, the rep of the reviewing organization, and admins; everyone else gets `404` |

---

## 19. Resource review and the background scanner

### 19.1 Rep review

On the Manage page each resource sent to the rep's organization shows the uploader, type and size, status, the automatic check result, and an expandable "File & IP declaration" section with a link to download the file. Pending resources come first.

| Decision | Allowed from | New status |
| --- | --- | --- |
| Publish | pending, hidden | published |
| Reject (note of at least 5 characters) | pending | rejected (final) |
| Take down | published | hidden |

Any other combination answers `400`. Reps can act only on resources of their own organization (`404` otherwise); students get `403`. Each decision records the reviewer and the time.

**Potential rule breach.** `resource_breach_warning()` returns a warning when the scan failed, has not finished yet, or found critical problems. Publishing such a file answers `409` until the rep confirms (`confirm_breach: yes`) that they opened and checked the file themselves.

- **API:** `POST /api/manage/resources/{id}` `{decision, note, confirm_breach}`
- **Backend:** `find_resource()`, `set_resource_status()`, `present_scan()`, `resource_scan_flags()`, `resource_breach_warning()`
- **Frontend:** `ResourceReview`

### 19.2 The scan worker

`bin/scan-worker.php` runs separately from the website (the `worker` service in Docker, or `php backend/bin/scan-worker.php`). Reading a 10 MB file can take a moment, so doing it in the background keeps uploads fast, and a crash on a strange file cannot break the site. `--once` scans the current queue and stops.

1. **Claim** (`scan_next_resource()`): pick the oldest queued resource and set it to `scanning` with `UPDATE … WHERE scan_status = 'queued'`, so two workers never scan the same file.
2. **Extract text** (`extract_resource_text()`): TXT/MD directly; PDF text streams; Word, PowerPoint and Excel through their ZIP/XML content; text files inside ZIPs. Size limits guard against zip bombs. Images and PDFs with almost no text are marked "check by eye".
3. **Look for risks** (`scan_text_for_risks()`, a pure function with no database).
4. **Duplicate check:** the same file (SHA-256) already uploaded by a different student is critical.
5. **Save** the findings (`done`), or a "check by eye" warning if scanning failed (`failed`).

| Kind | Finding | Severity |
| --- | --- | --- |
| Privacy | 3+ email addresses / 1–2 emails | Critical / Warning |
| Privacy | 3+ phone numbers / 1–2 numbers (Ghanaian and international) | Critical / Warning |
| Privacy | Ghana Card number; passport or ID card number | Critical |
| Privacy | Bank card number (Luhn check; ISBNs ignored) | Critical |
| Privacy | Student or index number; date of birth; a password; health information; bank details; grades; home address | Warning |
| Copyright | Known publisher together with an ISBN or a third-party copyright notice | Critical |
| Copyright | Someone else's © notice (critical when the student declared sole authorship) | Critical / Warning |
| Copyright | ISBN alone; publisher name alone; "All rights reserved" with an open licence | Warning |
| Copyright | Answer key, marking scheme, solutions manual, instructor material, test bank, model answers | Critical |
| Copyright | Exam paper, past questions, final or mid-term exam | Warning |
| Copyright | "Do not distribute", "for internal use only", "strictly confidential", "licensed to …" | Critical |
| Copyright | The file's properties name a different author | Warning |
| Copyright | Identical file already uploaded by another student | Critical |
| Check by eye | Images, scanned PDFs, unreadable or failed files | Warning |

Findings never repeat the personal data they found: emails are masked (`e***@example.org`) and phone numbers show only the last three digits. Critical findings are listed first (`sort_scan_flags()`). The scanner never decides; the rep does.

---

## 20. Study rooms

Study rooms let signed-in users meet online to study together or attend a class. They open from **Study rooms** in the main menu.

### 20.1 Two kinds of room

| | Focus room | Class |
| --- | --- | --- |
| Purpose | Study together to a shared Pomodoro timer | One host teaches at a scheduled time |
| Timer | 25/5, 50/10 or 90/15 minutes (focus/break) | None |
| Starts | Immediately | At its start time (at most 30 days ahead); the host can open it early |
| Chat | Before the timer starts and during breaks only | Open for the whole class |
| Microphones | Same as chat | Host any time; a student only when the host allows them |

### 20.2 Features and rules

- **Public or private.** Public rooms are listed for everyone. A private room has a 6-character invite code (letters and digits without the easily confused 0/O and 1/I/L), and behaves as if it does not exist (`404`) for anyone who has not joined it. Too many wrong codes give `429`.
- **The shared timer.** Nobody's browser runs the official timer. The server stores only when the timer started and works out the phase for everyone the same way: `elapsed = now − started`, `cycle = focus + break`, and `elapsed % cycle < focus` means focus, otherwise break (`room_timer()`).
- **Presence without a live connection.** The room page asks `GET /api/rooms/{id}` every few seconds. Each request records the person as present (`last_seen_at`); whoever was seen in the last 90 seconds counts as in the room. The window is generous because browsers slow down timers in background tabs.
- **Limits.** 25 people per room; 6 camera spots (a class host's camera is extra); 3 open rooms or upcoming classes per creator; 5 chat messages per person per 30 seconds; rooms nobody has been in for 12 hours close automatically.
- **What each person is working on** appears in the member list.
- **Host controls:** start or stop the timer, open a class early, let students talk, close the room. An admin can also close a room. A closed room answers `410`.

### 20.3 Video and sound (WebRTC)

Camera and microphone go **directly between browsers** (peer to peer). The server never sees the media. It only relays the short "signal" messages (`hello`, `offer`, `answer`, `bye`) two browsers exchange to connect. Each browser polls `GET /api/rooms/{id}/signals?after=N` for messages addressed to it. Signals expire after 60 seconds and are limited to 16 KB.

Because the server never touches the sound, the talking rules are also applied by every **listener's** browser: it plays only the people the server says may talk right now.

- **API:** see the `/api/rooms…` rows in chapter 22
- **Backend:** `backend/src/study-rooms/data.php` (rules, timer, queries), `backend/src/study-rooms/routes.php` (endpoints)
- **Frontend:** `frontend/src/study-rooms/` (`StudyRooms.jsx`, `StudyRoom.jsx`, `timer.jsx`, `call.js`)
- **Tests:** `tests/Unit/StudyRoomTimerTest.php`, `tests/Feature/StudyRoomsTest.php`

---

## 21. Sending email

Every part of the code sends email through one function, `send_mail($to, $subject, $body)`, which returns `true` or `false` and never throws. A mail server that is down must not break the page that asked for the email.

| Driver (`config.php` → `mail.driver`) | Behaviour |
| --- | --- |
| `log` (default) | Writes the email to `backend/storage/mail.log`. Development and tests never email real people. |
| `smtp` | Talks to a real mail server (for example Gmail with an app password) using our own SMTP client of about 60 lines, so no extra package is needed. |

SMTP settings and passwords go in `backend/src/config.local.php`, which is git-ignored. Header values have line breaks removed (`mail_header_text()`) to prevent header injection, and non-ASCII subjects are encoded as `=?UTF-8?B?…?=`. The wording of each email lives in `emails.php` as plain text.

---

## 22. API reference

Every answer is JSON except file downloads. Requests that change data must send the `X-CSRF-Token` header. Bodies are JSON, except uploads, which are `multipart/form-data`. `{id}` only matches a positive whole number.

| Endpoint | Access | Purpose |
| --- | --- | --- |
| `GET /api/session` | Anyone | `user` (or null), `csrf_token` |
| `GET /api/meta` | Anyone | Fixed lists for forms and filters, recommendation rules |
| `POST /api/login` | Anyone | `{email, password}` → `user, csrf_token, message`; `403`, `422`, `429` |
| `POST /api/logout` | Anyone | Clears the session → new `csrf_token` |
| `POST /api/register` | Guests | Creates a pending student → `201`; `409`, `422` |
| `POST /api/password/forgot` | Anyone | `{email}` → same message every time |
| `POST /api/password/reset` | Anyone | `{token, password, password_confirm}`; `422` invalid or expired link |
| `GET /api/home` | Anyone | Closing soon, deadlines coming up, this week, totals |
| `GET /api/explore` | Anyone | `filters, active_filter_count, counts, results` |
| `GET /api/opportunities/{id}` | Anyone | `opportunity, similar`; `404` if not published |
| `GET /api/events` | Anyone | `category, days[]` |
| `GET /api/events/{id}` | Anyone | `event, organization, more`; `404` if hidden for this viewer |
| `POST /api/events/{id}/register` | Students | Book a place; `409` full |
| `DELETE /api/events/{id}/register` | Students | Cancel the booking |
| `GET /api/organizations` | Anyone | `category, organizations` |
| `GET /api/organizations/{id}` | Anyone | `organization, events, opportunities` |
| `POST /api/toggle` | Signed in | `{kind, id}` → `is_on, message` |
| `GET /api/dashboard` | Signed in | Summary, recommendations, deadlines, events, follows |
| `GET /api/saved` | Signed in | `deadline_groups, events` |
| `GET /api/calendar` | Signed in | Month grid, agenda, clashes |
| `GET /api/calendar.ics` | Signed in | iCalendar download |
| `GET /api/preferences` | Signed in | `interests, followed, preview` |
| `PUT /api/preferences/interests` | Signed in | `{interests}` |
| `POST /api/preferences/reset` | Signed in | Deletes interests, saved items and follows |
| `GET /api/profile` | Signed in | Account, stats, interests, follows, uploads, role shortcut |
| `PUT /api/profile` | Signed in | `{name}` |
| `PUT /api/profile/password` | Signed in | `{current_password, password, password_confirm}` |
| `GET/POST/DELETE /api/profile/avatar`, `/cover` | Signed in | Own picture: view, upload (field `image`), remove |
| `GET /api/resources` | Anyone | `resources, my_uploads, can_share` |
| `GET /api/resources/options` | Students, admins | Organizations grouped by campus |
| `POST /api/resources` | Students, admins | Multipart upload → `201`; `413`, `422` |
| `GET /api/resources/{id}/download` | See 18.3 | File as attachment; `404` if not allowed |
| `GET /api/manage` | Org reps | Organization, events, resources |
| `GET /api/manage/events/new` | Org reps | Default form values |
| `GET /api/manage/events/{id}` | Org reps | Form values of an own event |
| `POST /api/manage/events` | Org reps | Create (pending) → `201` |
| `PUT /api/manage/events/{id}` | Org reps | Edit (back to pending) |
| `DELETE /api/manage/events/{id}` | Org reps | Delete an own event |
| `POST /api/manage/resources/{id}` | Org reps | `{decision, note, confirm_breach}` |
| `GET /api/approvals` | Campus reps, admins | Sign-ups to review |
| `POST /api/approvals/{id}` | Campus reps, admins | `{decision, note}` |
| `GET /api/admin` | Admins | Queue, charts, accounts, resources, pending sign-ups |
| `POST /api/admin/review` | Admins | `{type, id, decision, note}` |
| `DELETE /api/admin/resources/{id}` | Admins | Delete a resource and its file |
| `GET /api/rooms` | Signed in | Rooms you can see and the create-form choices |
| `POST /api/rooms` | Signed in | Create `{kind, name, topic, visibility, timer \| date + time}` |
| `POST /api/rooms/join` | Signed in | Join a private room by code |
| `GET /api/rooms/{id}` | Members | Timer, people, chat; also marks you present |
| `POST /api/rooms/{id}/join`, `/leave` | Signed in | Join a public room / leave |
| `PUT /api/rooms/{id}/task` | Members | What you are working on |
| `PUT /api/rooms/{id}/media` | Members | Camera and microphone state |
| `POST /api/rooms/{id}/messages` | Members | Chat message; `429` if too fast |
| `POST /api/rooms/{id}/timer` | Host | Focus rooms: start or stop |
| `POST /api/rooms/{id}/open` | Host | Classes: open early |
| `POST /api/rooms/{id}/members/{userId}/speak` | Host | Classes: let a student talk |
| `GET /api/rooms/{id}/signals?after=N` | Members | Video-call connection messages for you |
| `POST /api/rooms/{id}/signals` | Members | Send one to someone in the room |
| `DELETE /api/rooms/{id}` | Host, admins | Close the room or end the class |

---

## 23. Data model

MySQL 8, created by `backend/database/schema.sql` and filled with fictional sample data by `seed.sql` (dates are relative to the day of import). Files in `backend/database/migrations/` update an existing database to the current schema without losing data. All dates are stored in UTC; Ghana is UTC+0 all year, so stored times equal campus times.

| Table | Holds | Notable columns and rules |
| --- | --- | --- |
| `campuses` | Campuses | Name and short name |
| `interests` | The 10 interests | Slug primary key |
| `organizations` | Student organizations | Category ENUM, campus, colour, member count, founding year, contact |
| `users` | Accounts | Unique email, `password_hash`, `role` ENUM(student, org_rep, campus_rep, admin), `status` ENUM(pending, active, rejected), campus, organization (reps), reviewer and note, picture file names |
| `opportunities` | Scholarships, internships, … | Category, location mode, deadline (NULL = rolling), source, `status` ENUM(published, pending, rejected), review note; index (status, deadline) |
| `events` | Campus events | Organization, times, capacity, `registration` ENUM(open, rsvp), `visibility` ENUM(public, campus), status, review note; index (status, starts_at) |
| `event_registrations` | RSVP bookings | Primary key (event, user) |
| `resources` | Uploaded study files | Stored and original name, MIME type, size, IP declaration, licence, scan status/flags/SHA-256, `status` ENUM(pending, published, hidden, rejected), reviewer |
| `*_interests` | Interest tags of organizations, opportunities, events, users | Join tables; primary key = (item id, interest) |
| `saved_opportunities`, `saved_events`, `follows` | Student choices | Join tables; primary key = (user id, item id) |
| `password_resets` | Reset links | User, SHA-256 of the token, expiry, used time |
| `reminder_log` | Reminders already emailed | (user, opportunity, stage) is unique |
| `study_rooms` | Focus rooms and classes | Kind, host, visibility, invite code, timer settings and start, class start, `status` ENUM(open, closed) |
| `study_room_members` | Who joined which room | Last seen, task, camera, microphone, may speak |
| `study_room_messages` | Room chat | Room, author, body, time |
| `study_room_signals` | Video-call connection messages | Sender, receiver, kind, payload; deleted after 60 seconds |

Foreign keys keep the data consistent, and `ON DELETE CASCADE` removes dependent rows automatically. Interests for many rows are loaded in one query by `attach_interests()`.

---

## 24. Security

| Threat | Protection | Implemented in |
| --- | --- | --- |
| SQL injection | Every query uses PDO prepared statements with `?` placeholders; real (not emulated) prepares | `db()`, `fetch_all()`, `fetch_one()`, `execute()` |
| Cross-site scripting | React escapes every value; no `dangerouslySetInnerHTML`; JSON encodes `< > &` as `<` etc.; `nosniff` | `send_json()`, all components |
| Cross-site request forgery | Session token sent in `X-CSRF-Token` on every POST/PUT/DELETE and compared with `hash_equals()` | `csrf_token()`, `verify_csrf()`, `dispatch()`, `api.js` |
| Password theft | bcrypt with salt (`password_hash()`); hash never sent to the browser | `create_student_account()`, `attempt_login()`, `present_user()` |
| Password guessing | 30-second lock after 5 failures; neutral error message | `POST /api/login` |
| Account enumeration | Same answer for wrong email or password, and for every forgot-password request; status message only after the password matched | `routes/account.php`, `routes/password.php` |
| Reset link theft | Random 256-bit token; only its hash stored; 60-minute expiry; single use | `routes/password.php`, `data/password_resets.php` |
| Fake accounts | New students must be approved by a campus rep; a rejected account loses its session at once | `routes/approvals.php`, `current_user()` |
| Session hijacking / fixation | HttpOnly, SameSite=Lax, Secure on HTTPS; new session id at sign-in, sign-out and password change | `start_secure_session()`, `log_in()`, `log_out()` |
| Broken access control | Role checks in every protected route; ownership and campus in SQL | `require_role()`, `find_event_for_organization()`, `event_visibility_condition()`, `approval_reviewer()` |
| Race conditions | Row lock for event capacity; conditional `UPDATE` for scan claims and reset links | `register_for_event()`, `scan_next_resource()`, `use_password_reset()` |
| Open redirect | Only local return paths accepted after sign-in | `safeReturnPath()` |
| Clickjacking | `X-Frame-Options: DENY`, `frame-ancestors 'none'` | `send_security_headers()` |
| Content injection | API Content-Security-Policy `default-src 'none'`; Referrer-Policy; Permissions-Policy | `send_security_headers()` |
| Email header injection | Line breaks removed from header values | `mail_header_text()` |
| Unsafe links | Only `https://` source links are sent; external links use `rel="noopener noreferrer"`; organization colours validated | `present_opportunity()`, `present_organization()` |
| Unsafe uploads | Type from content, size limit, random names outside the web root, downloaded as attachment, permission check | `check_uploaded_file()`, `check_profile_image()`, `create_resource()`, `can_download_resource()` |
| Flooding | Chat and invite-code attempts are rate limited | `study-rooms/routes.php` |
| Exposed source and secrets | Only `backend/public/` is served; other folders deny access; `config.local.php` and `.env` are git-ignored; workers refuse to run from the web; error details hidden unless debug is on | `.htaccess` files, `bootstrap.php`, `bin/*.php` |

---

## 25. Errors and status codes

Any handler can stop with `abort(status, message, errors)`. It throws an `HttpError`, which `public/index.php` turns into `{"error": "…", "errors": {field: message}}`. Unexpected exceptions answer `500` with a friendly message; details appear only in debug mode and always go to the server log.

| Status | Meaning | How React reacts |
| --- | --- | --- |
| 200 / 201 | Success / created | Shows the data or the message |
| 400 | Bad request or missing CSRF token | Error message |
| 401 | Not signed in | Redirect to `/login?return=…` |
| 403 | Wrong role, or account not approved | "Not allowed" page, or the message on the sign-in form |
| 404 | Not found, unpublished, or hidden for this viewer | "Page not found" |
| 405 | Wrong HTTP method (with an `Allow` header) | – |
| 409 | Conflict: already signed in, event full, room full, class not started, breach not confirmed | Error message |
| 410 | Study room closed | Message with a link back to Study rooms |
| 413 | Upload too large | Error message |
| 422 | Form errors | "Please fix *n* fields below." plus a message under each field |
| 429 | Too many attempts (sign-in, invite codes, chat) | Error message |
| 500 | Server or database error | "Something went wrong" page |

---

## 26. Backend function reference

Grouped by file in `backend/src/`. Signatures are shortened.

### HTTP layer

| Function | Purpose |
| --- | --- |
| `route(method, pattern, handler)` | Registers a handler for a method and path such as `/api/events/{id}` |
| `route_regex(pattern)` | Turns a pattern into a regular expression; `{id}` matches positive whole numbers only |
| `request_path()` | The path from `/api/` onwards, so the API works in any sub-folder (AMPPS) |
| `dispatch(method, path)` | Finds the route, checks CSRF for non-GET requests, runs the handler and sends its JSON; `404`/`405` otherwise |
| `abort(status, message, errors)` | Stops the request with an error (throws `HttpError`) |
| `abort_with_form_errors(errors)` | `422` with "Please fix *n* fields below." and the field messages |
| `send_json(data, status)` | JSON with no-store caching and HTML-safe encoding |
| `present_opportunity()`, `present_event()`, `present_organization()`, `present_recommendation()`, `present_resource()`, `present_interests()`, `deadline_tone()` | Turn database rows into the JSON the React app shows (`http/present.php`) |

### Helpers, security and accounts

| Function | Purpose |
| --- | --- |
| `app_config()` | Settings from `config.php`, overridden by `config.local.php` and environment variables |
| `request_input()`, `input_text()`, `input_raw()`, `input_list()`, `query_text()` | Read submitted values (JSON body, or `$_POST` for uploads) |
| `lines()`, `plural()` | Small text helpers |
| `start_secure_session()`, `send_security_headers()` | Cookie flags and security headers |
| `csrf_token()`, `verify_csrf()` | Create and check the CSRF token |
| `current_user()`, `is_signed_in()`, `has_role()` | The signed-in active user, looked up once per request |
| `attempt_login()`, `account_status_message()`, `log_in()`, `log_out()` | Sign in and out |
| `require_login()`, `require_role(...roles)` | `401` for guests, `403` for other roles |
| `present_user()` | The safe public fields of a user |
| `validate_registration()`, `name_error()`, `new_password_errors()` | Account rules |
| `validate_event_form()`, `event_form_times()`, `validate_resource_form()` | Event and upload rules |

### Database and dates

| Function | Purpose |
| --- | --- |
| `db()`, `fetch_all()`, `fetch_one()`, `execute()` | Shared PDO connection and prepared queries |
| `campus_timezone()`, `now_on_campus()` | Africa/Accra time |
| `from_database()`, `to_database()`, `timestamp_of()` | Convert between UTC database text and campus time |
| `calendar_days_between()`, `days_until()` | Calendar days in campus time |
| `format_date()`, `format_time()`, `format_event_range()`, `day_key()` | Display formats |

### Feature logic

| File | Functions |
| --- | --- |
| `deadlines.php` | `is_closed()`, `deadline_bucket()`, `deadline_label()`, `compare_deadlines()`, `group_by_deadline()` |
| `schedule.php` | `events_overlap()`, `find_clashes()`, `clashing_event_ids()` |
| `recommend.php` | `score_item()`, `recommend()` |
| `search.php` | `normalize_text()`, `tokenize()`, `within_one_edit()`, `match_quality()`, `build_search_index()`, `score_document()`, `read_explore_filters()`, `explore_query_string()`, `count_active_filters()`, `passes_filters()`, `run_search()`, `compare_search_results()` |
| `moderation.php` | `moderation_flags()` |
| `analytics.php` | `count_by_category()`, `deadlines_per_week()` |
| `ics.php` | `build_ics_calendar()`, `ics_escape()`, `ics_utc_time()`, `ics_fold_line()` |
| `taxonomy.php` | Fixed lists (interests, categories, roles), `interest_labels()` |
| `resource_scan.php` | `scan_next_resource()`, `scan_resource_file()`, `extract_resource_text()` and its helpers, `scan_text_for_risks()`, `mask_email()`, `luhn_valid()`, `sort_scan_flags()`, `resource_scan_flags()`, `resource_breach_warning()` |
| `reminders.php` | `reminder_stage()`, `send_due_reminders()` |
| `mail.php` | `send_mail()`, `build_mail_message()`, `mail_header_text()`, `mail_encode_header()`, SMTP and log delivery |
| `emails.php` | `app_url()`, `first_name()`, `password_reset_link()`, `password_reset_email()`, `deadline_reminder_email()` |
| `study-rooms/data.php` | `room_timer()`, `room_timer_now()`, `room_is_live()`, `room_chat_is_open()`, `room_may_talk()`, `is_room_host()`, `validate_room_form()`, `normalize_room_code()`, `new_room_code()`, room, member, chat and signal queries |
| `study-rooms/routes.php` | `present_room_summary()`, `visible_room()`, `member_room()` and the room endpoints |

### Data access (`data/*.php`, all SQL)

| File | Functions |
| --- | --- |
| `campuses.php` | `get_campuses()` |
| `events.php` | `event_visibility_condition()`, `get_events()`, `find_event()`, `find_event_for_organization()`, `get_events_for_organization()`, `create_event()`, `update_event()`, `delete_event()`, `set_event_status()`, `register_for_event()`, `cancel_event_registration()`, `has_event_registration()`, `count_event_registrations()` |
| `opportunities.php` | `get_opportunities()`, `find_opportunity()`, `set_opportunity_status()` |
| `organizations.php` | `get_organizations()`, `find_organization()` |
| `interests.php` | `attach_interests()`, `replace_interests()` |
| `users.php` | `find_user_by_id()`, `find_user_by_email()`, `create_student_account()`, `get_student_profile()`, `set_user_interests()`, `toggle_link()`, `reset_student_data()`, `get_signups_for_review()`, `set_account_status()`, `get_account_details()`, `update_user_name()`, `update_user_password()`, profile picture functions |
| `resources.php` | `get_published_resources()`, `get_resources_by_uploader()`, `get_resources_for_organization()`, `get_all_resources()`, `get_reviewing_organizations()`, `find_resource()`, `can_download_resource()`, `check_uploaded_file()`, `create_resource()`, `set_resource_status()`, `delete_resource()`, `format_file_size()` |
| `password_resets.php` | `create_password_reset()`, `password_reset_sent_recently()`, `find_valid_password_reset()`, `use_password_reset()`, `delete_password_resets()` |
| `reminders.php` | `get_reminder_candidates()`, `reminder_already_sent()`, `record_reminder()` |

### Command-line workers (`backend/bin/`)

| File | Purpose |
| --- | --- |
| `scan-worker.php` | Scans uploaded resources in the background (`--once` to scan the queue and stop) |
| `reminder-worker.php` | Sends deadline reminder emails (`--once`, or hourly) |

---

## 27. Frontend reference

### 27.1 Infrastructure (`frontend/src/`)

| Name | File | Purpose |
| --- | --- | --- |
| `main.jsx` | `main.jsx` | Starts React with the router, session provider and stylesheet |
| `App` | `App.jsx` | The route table; shows loading or "not available" while the session loads |
| `api`, `ApiError`, `setCsrfToken()` | `api.js` | `fetch` wrapper: JSON bodies, CSRF header, readable errors |
| `safeReturnPath()` | `api.js` | Only local paths allowed as the return address after sign-in |
| `SessionProvider`, `useSession()` | `session.jsx` | Shares the user, the fixed lists and flash messages (`notify()`) |
| `useApi(path)` | `hooks.js` | Loads JSON, keeps old data while reloading, ignores late answers; `reload()` |
| `useTitle()`, `useFocusFirstError()` | `hooks.js` | Browser tab title; focus the first invalid field |

### 27.2 Shared components (`components/`)

| Component | Purpose |
| --- | --- |
| `Layout` | Skip link, header with role-specific navigation, mobile menu (closes on Escape and navigation), account menu, flash message, footer |
| `ToggleButton` | Save / I'm interested / Follow |
| `OpportunityCard`, `EventCard`, `OrganizationCard`, `ItemCard` | Cards for lists and search results |
| `RecommendationCard` | Card with the expandable "why" box and score |
| `ResourceCard` | Public resource with Download |
| `BarChart` | SVG bar chart with a table version |
| `ApiView`, `ErrorView`, `Loading`, `NotFound` | Loading, `401` → sign in, `403`, `404` and error states |
| `PageHeader`, `EmptyState`, `Notice`, `Badge`, `DeadlineBadge`, `InterestBadges`, `OrgAvatar`, `LogoMark` | Small display pieces |
| `FieldError`, `errorProps()`, `FormAlert`, `InterestChips` | Accessible form errors and interest checkboxes |
| `scan.jsx` | Scan results and breach warnings for reviewers |

### 27.3 Pages and addresses

| Address | Component | API |
| --- | --- | --- |
| `/` | `Home` | `/api/home` |
| `/explore` | `Explore` | `/api/explore` |
| `/opportunities/:id`, `/events/:id`, `/organizations/:id` | `OpportunityPage`, `EventPage`, `OrganizationPage` | detail endpoints, RSVP |
| `/events`, `/organizations` | `Events`, `Organizations` | list endpoints |
| `/login`, `/register` | `Login`, `Register` | `/api/login`, `/api/register` |
| `/forgot-password`, `/reset-password` | `ForgotPassword`, `ResetPassword` | `/api/password/…` |
| `/dashboard`, `/saved`, `/calendar`, `/preferences` | `Dashboard`, `Saved`, `Calendar`, `Preferences` | personal endpoints |
| `/profile` | `Profile` | `/api/profile…` |
| `/resources`, `/resources/new` | `Resources`, `ResourceUpload` | `/api/resources…` |
| `/rooms`, `/rooms/:id` | `StudyRooms`, `StudyRoom` | `/api/rooms…` |
| `/manage`, `/manage/events/new`, `/manage/events/:id` | `Manage`, `ManageEvent` | `/api/manage…` |
| `/approvals` | `Approvals` | `/api/approvals…` |
| `/admin` | `Admin` | `/api/admin…` |
| `/about`, anything else | `About`, `NotFound` | `/api/meta` (loaded at start) |

### 27.4 Accessibility

- Semantic HTML: headings, lists, `<nav>`, labelled fields, fieldsets with legends.
- Skip link to the main content; visible focus outlines; the menus work with the keyboard and Escape, and focus returns to the menu button.
- `aria-pressed` on toggle buttons and descriptive `aria-label`s ("Save Volta STEM Scholarship").
- Form errors linked with `aria-invalid` / `aria-describedby`; focus moves to the first error.
- Result counts announced with `aria-live`; charts have text descriptions and table versions; the calendar grid has an equivalent agenda.

---

## 28. Testing

The automated tests are in `backend/tests/` and run with PHPUnit. There are 136 test methods across 15 test classes. The React app is checked by a production build in CI.

| Suite | What it proves |
| --- | --- |
| Unit (`tests/Unit`) | Recommendation rules and ordering; search normalisation, scoring, typos and filters; dates and deadline buckets; clash detection; `.ics` escaping and folding; moderation hints; analytics; validators; the resource scanner; the study-room timer and talking rules; the router's `{id}` matching; presenters removing unsafe links and colours |
| Feature / API (`tests/Feature`) | Runs the real API against a fresh test database: public endpoints; `401`/`403`/`404`/`405` answers; JSON encoding of `<script>`; security headers and cookie flags; registration, approval and sign-in; CSRF rejection; saving and following; recommendations; calendar clashes and `.ics`; campus-only visibility; the submit → review → publish workflow; ownership checks; resource upload, review and scanning; profile changes and pictures; password reset and reminder emails; event registration and capacity; study rooms |

Run them from `backend/` with `vendor/bin/phpunit` (a MySQL test database is needed; see the README).

CI (GitHub Actions) runs on every pull request and every push to `main`: a PHP syntax check, all tests against a throw-away MySQL, `composer audit`, a Docker build of the backend, and `npm ci` plus `npm run build` for the frontend.

---

## 29. Known limitations

- **Sample data only.** All content is fictional, and the analytics describe that sample content.
- **Rule-based recommendations.** The weights were chosen by the team, not learned from data.
- **Search runs in PHP memory.** Fine for hundreds of items; thousands would need MySQL full-text search and pagination.
- **One campus time zone** (Africa/Accra).
- **Sign-in throttling is per browser session.** A real deployment should also limit attempts per account or IP address.
- **Study room video is peer to peer.** Every browser sends its camera to every other browser, hence the 6 camera spots. Browsers learn each other's IP addresses to connect, and cameras only work on `https://` or `localhost`. Strict networks may block direct connections; a TURN relay server can be added to `ice_servers` in `config.local.php`. A modified browser could still send sound when it should not, since the server never sees the media.
- **Polling, not push.** Study rooms and video signals are updated by polling every few seconds rather than WebSockets.
- **Email needs setup.** By default emails go to `storage/mail.log`; real sending needs SMTP settings.
- **JavaScript is required** for the React app.
- **No production deployment yet.** Docker runs the Vite development server. Production needs `npm run build`, the built files served from the same domain as the API, and a Content-Security-Policy for the React pages.
- **No automated UI or accessibility tests** for the React pages; these are checked by hand (keyboard, screen reader, zoom, phone width).
- **The hypotheses are unvalidated** until the survey and interviews are done.

# COLEGIO DE STA. TERESA DE AVILA
## School of Information Technology

---

# EVENT RSVP AND ATTENDANCE MANAGEMENT SYSTEM

**ITELEC3 – IT Elective 3**
**SYSTEM DEVELOPMENT DOCUMENTATION**

---

**Prepared by:**
- LUCERO, John Renwel R.
- CORREA, Justin

**Submitted to:**
Ms. Image Marie Y. Maiquez

**Date Submitted:**
May 2026

---

## Table of Contents

| Chapter | Page |
|---|---|
| **CHAPTER 1: INTRODUCTION** | |
| Background of the Study | |
| Objectives of the Study | |
| Scope and Limitations | |
| Significance of the Study | |
| **CHAPTER 2: SYSTEM DESIGN** | |
| System Overview | |
| System Methodology | |
| System Architecture | |
| Data Flow Diagram | |
| Gantt Chart | |
| Entity Relationship Diagram | |
| **CHAPTER 3: SYSTEM DEVELOPMENT** | |
| Development Tools | |
| Database Design | |
| System Modules | |
| Coding Structure | |
| **CHAPTER 4: SYSTEM IMPLEMENTATION** | |
| User Interface Design | |
| System Features | |
| **CHAPTER 5: CONCLUSION AND RECOMMENDATION** | |
| Conclusion | |
| Recommendations | |
| References | |
| Appendices | |

---

# CHAPTER 1: INTRODUCTION

## Background of the Study

Managing event attendance and collecting RSVP responses manually has long been a challenge for event organizers, particularly within academic and organizational settings. The traditional approach of using paper-based sign-up sheets, verbal confirmations, or informal messaging platforms leads to inaccuracies, delayed responses, and difficulty in tracking the actual number of attendees.

The Event RSVP and Attendance Management System was developed to address these inefficiencies. The system provides a centralized digital platform where an administrator can create events, manage user accounts, send invitations to selected invitees, and track RSVP responses in real time. Invitees can log in and respond to event invitations by selecting their attendance status: Attending, Not Attending, or Maybe. Additionally, the admin can mark physical attendance on the day of the event, enabling accurate post-event reporting.

This system was developed using PHP, PDO, MySQL (MariaDB), Bootstrap, JavaScript, AJAX, and SweetAlert — technologies chosen for their stability, accessibility, and suitability for a web-based application environment.

## Objectives of the Study

### General Objective
To develop a user-friendly Event RSVP and Attendance Management System that enables event organizers to create events, send invitations, collect RSVP responses, and manage physical attendance efficiently through a web-based platform.

### Specific Objectives
1. To allow the admin to create, update, and delete event records through a management dashboard.
2. To enable the admin to create user accounts and send event invitations to selected invitees.
3. To allow invitees to log in and submit their RSVP response (Attending, Not Attending, or Maybe) for events they have been invited to.
4. To provide real-time updates to event organizers regarding the number of confirmed, pending, and declined attendees.
5. To implement a notification system using SweetAlert for both event organizers and invitees.
6. To allow the admin to mark actual attendance (Present/Absent) for each event.
7. To display data analytics in the form of charts and summary statistics for informed decision-making.

## Scope and Limitations

### Scope
The system covers the following functionalities:
- User account management (admin creates and manages invitee accounts)
- Event creation and management (CRUD operations)
- Invitation system (admin selects users and sends invitations to a specific event)
- RSVP response collection (Attending, Not Attending, Maybe, Pending)
- Attendance marking (Present/Absent per user per event)
- Data analytics dashboard (pie chart, bar chart, RSVP summary counts)
- Search functionality for events and users
- Session-based authentication with role separation (admin vs. invitee)

### Limitations
- The system does not send automated email notifications. Invitation delivery is done manually by the admin through copying credentials.
- The system is designed for single-organization use and does not support multi-tenant environments.
- The system does not support recurring or multi-day events.
- Password recovery or "Forgot Password" functionality is not included in this version.
- The system is accessible only within a local server environment (XAMPP/WAMP) unless deployed to a hosting server.

## Significance of the Study

This system benefits the following stakeholders:

**Event Organizers / Admin:** The system eliminates the need for manual tracking of RSVPs and physical attendance. The admin can view real-time counts, manage user accounts, and generate visual analytics all from one dashboard.

**Invitees / Users:** Invitees can easily respond to event invitations from any device with a browser, and they receive clear visual feedback on their RSVP status on the event page.

**Organizations:** Schools, companies, and other organizations that hold events regularly can reduce planning overhead, improve resource allocation (catering, seating, materials), and maintain a clean record of event participation.

**Future Developers:** The system provides a clean, modular codebase that can be extended to include features such as email notifications, QR code check-in, or mobile application integration.

---

# CHAPTER 2: SYSTEM DESIGN

## System Overview

The Event RSVP and Attendance Management System is a web-based application that operates through three primary components: a client-side interface, a PHP-powered application layer, and a MariaDB/MySQL database.

The system supports two types of users: the **Admin** (event organizer) and the **Invitee** (event attendee). The admin manages the entire system — creating events, managing user accounts, sending invitations, and marking attendance. The invitee logs in to view events they have been invited to and submits their RSVP response.

All interactions between the frontend and backend are handled through HTTP requests, with AJAX used for dynamic operations that require no page reload (such as submitting RSVP responses). SweetAlert2 is used throughout for modern, styled notification dialogs and toast messages.

## System Methodology

The system was developed using an **Agile-inspired iterative approach** within a structured 6-week development timeline. Each week focused on a specific deliverable, allowing the team to test and refine individual modules before integration.

The development process followed these phases:
1. **Planning** – Define requirements, identify stakeholders, and finalize the project proposal.
2. **Database Design** – Design the entity-relationship model and create the database schema.
3. **System Development** – Build the frontend UI and backend PHP logic for each module.
4. **Integration** – Connect all components using AJAX and SweetAlert for a seamless experience.
5. **Testing and Debugging** – Test all features for correctness, security, and usability.
6. **Finalization** – Prepare documentation and deploy the finished system.

## System Architecture

The system follows a **3-Tier Architecture** model:

### Tier 1 — Presentation Layer (Client)
The user interface is rendered in a web browser and built using:
- **HTML5** for structure
- **CSS3 / Bootstrap 5.3** for responsive layout and styling
- **JavaScript** for client-side interactivity
- **AJAX (Fetch API)** for asynchronous communication with the server without page reloads
- **SweetAlert2** for styled alert boxes, confirmation dialogs, and toast notifications
- **Chart.js** for rendering the RSVP doughnut and bar charts on the admin dashboard

Pages: `login.php`, `rsvp.php`, `admin.php`

### Tier 2 — Application Layer (Server)
The business logic is handled by PHP running on an Apache server (via XAMPP). This layer includes:
- **Session Manager** (`config/session.php`) — Manages login sessions and role verification
- **Database Connection** (`config/db_connect.php`) — Establishes the PDO connection to MariaDB
- **Login Handler** (`API/login/login_handler.php`, `logout.php`) — Authenticates users and manages sessions
- **Event Manager** (`API/admin/create_event.php`, `update.php`, `delete.php`) — Handles event CRUD
- **RSVP Handler** (`API/rsvp/update_rsvp.php`) — Processes RSVP responses via AJAX
- **Invite Handler** (`API/admin/send_invites.php`) — Creates Pending RSVP records for selected users
- **Attendance Handler** (`API/admin/mark_attendance.php`) — Records Present/Absent for each user per event
- **User Manager** (`API/admin/create_user.php`, `delete_user.php`) — Manages invitee accounts

**PDO (PHP Data Objects)** is used throughout the application layer for all database interactions. PDO uses prepared statements to prevent SQL injection attacks and provides a consistent, reliable interface to the MariaDB database.

### Tier 3 — Data Layer (Database)
The database `event_rsvp_system` runs on **MariaDB** and contains four tables:
- `users` — stores admin and invitee accounts
- `events` — stores all event details
- `rsvp` — stores RSVP responses (including Pending invitations)
- `attendance` — stores physical attendance records marked by the admin

*(See System Architecture diagram: `event_rsvp_architecture.dio`)*

## Data Flow Diagram

### Context Diagram (Level 0)
The system has two external entities:
- **Admin** — Creates events, manages users, sends invites, marks attendance, views analytics
- **User/Invitee** — Logs in, views invited events, submits RSVP responses

Data flows from both entities into the central **Event RSVP System** process, which reads and writes to the four data stores (Users, Events, RSVP, Attendance).

### Level 1 DFD
The system is decomposed into six major processes:
- **P1: User Authentication** — validates login credentials against the Users data store
- **P2: Manage Events** — admin creates/edits/deletes events stored in the Events data store
- **P3: Send Invitations** — admin selects users and event; system inserts Pending RSVP records
- **P4: Submit RSVP Response** — user selects their response; saved to RSVP data store
- **P5: Mark Attendance** — admin checks off who attended; saved to Attendance data store
- **P6: View Analytics & Reports** — reads from RSVP and Attendance stores to generate charts and summaries

*(See Data Flow Diagram: `event_rsvp_dfd.dio`)*

## Gantt Chart

| Week | Task |
|------|------|
| Week 1 | Planning and Proposal |
| Week 2 | Database Design |
| Week 3 | System Development |
| Week 4 | Integration (AJAX, SweetAlert) |
| Week 5 | Testing and Debugging |
| Week 6 | Finished Work and Documentation |

*(Create the Gantt chart in ProjectLibre based on the table above)*

## Entity Relationship Diagram

The database consists of four tables with the following relationships:

- **users** (1) ──< (many) **events** — One admin creates many events (`created_by` FK)
- **users** (1) ──< (many) **rsvp** — One user has many RSVP records
- **events** (1) ──< (many) **rsvp** — One event has many RSVP responses
- **users** (1) ──< (many) **attendance** — One user has many attendance records
- **events** (1) ──< (many) **attendance** — One event has many attendance records

*(See ERD code in `event_rsvp_erd.dbml` — paste into dbdiagram.io to render the diagram)*

---

# CHAPTER 3: SYSTEM DEVELOPMENT

## Development Tools

| Tool | Description |
|------|-------------|
| **PHP 8.x** | Server-side scripting language for backend logic, form handling, and database operations |
| **PDO (PHP Data Objects)** | Database abstraction layer used for secure, prepared-statement-based SQL queries |
| **MariaDB / MySQL** | Relational database management system used to store all system data |
| **XAMPP** | Local development environment that bundles Apache, PHP, and MariaDB |
| **phpMyAdmin** | Web-based GUI for database management, table creation, and query execution |
| **Bootstrap 5.3** | CSS framework for responsive, mobile-friendly UI design |
| **JavaScript / AJAX** | Client-side scripting and asynchronous HTTP requests for dynamic interactions |
| **SweetAlert2** | JavaScript library for modern, styled alert and toast notifications |
| **Chart.js** | JavaScript charting library for rendering analytics charts on the admin dashboard |
| **Google Fonts (Inter)** | Web font used throughout the system for clean, modern typography |
| **Visual Studio Code** | Code editor used for development |

## Database Design

The database `event_rsvp_system` contains four tables:

### users
Stores all registered users (admins and invitees).

| Field | Type | Description |
|-------|------|-------------|
| user_id | INT (PK, AUTO_INCREMENT) | Unique user identifier |
| name | VARCHAR(100) | Full name of the user |
| email | VARCHAR(100) UNIQUE | Login email address |
| password | VARCHAR(255) | Bcrypt-hashed password |
| role | ENUM('admin','invitee') | User role |
| created_at | TIMESTAMP | Account creation timestamp |

### events
Stores all events created by the admin.

| Field | Type | Description |
|-------|------|-------------|
| event_id | INT (PK, AUTO_INCREMENT) | Unique event identifier |
| title | VARCHAR(150) | Event name |
| description | TEXT | Event description |
| date | DATE | Event date |
| time | TIME | Event time |
| location | VARCHAR(150) | Venue |
| created_by | INT (FK → users.user_id) | Admin who created the event |
| created_at | TIMESTAMP | Record creation timestamp |
| status | ENUM('active','upcoming','completed') | Current event status |
| max_attendees | INT | Maximum capacity |

### rsvp
Stores RSVP responses for each user-event combination.

| Field | Type | Description |
|-------|------|-------------|
| rsvp_id | INT (PK, AUTO_INCREMENT) | Unique RSVP identifier |
| event_id | INT (FK → events.event_id) | Associated event |
| user_id | INT (FK → users.user_id) | Responding user |
| response | ENUM('Attending','Not Attending','Maybe','Pending') | User's response |
| responded_at | TIMESTAMP | Last response update timestamp |
| created_at | TIMESTAMP | Record creation (invitation sent) timestamp |

### attendance
Stores physical attendance records marked by the admin.

| Field | Type | Description |
|-------|------|-------------|
| attendance_id | INT (PK, AUTO_INCREMENT) | Unique attendance record |
| user_id | INT (FK → users.user_id) | Attending user |
| event_id | INT (FK → events.event_id) | Associated event |
| status | ENUM('Present','Absent') | Physical attendance status |
| marked_at | TIMESTAMP | When attendance was recorded |

## System Modules

### 1. CRUD Module
This module manages the full lifecycle of event records. The admin can:
- **Create** a new event via the "New Event" modal in the admin dashboard
- **Read** all events from the events table, displayed in a searchable data table
- **Update** event details (title, description, date, time, location, status) via an edit modal
- **Delete** events with a confirmation dialog; associated RSVPs are also removed

### 2. Search Module
A real-time search input field is provided on the Events tab and Users tab. As the admin types, rows in the table are filtered dynamically using JavaScript without any page reload.

### 3. Data Analytics Module
The admin dashboard displays:
- **4 Stat Cards** — Total Events, Total RSVPs, Confirmed (Attending), Maybe/Pending
- **Doughnut Chart** — Visual breakdown of RSVP responses (Attending / Not Attending / Maybe)
- **Bar Chart** — Number of RSVPs per event
- **Attendance Summary** — Per-event cards showing Present, Absent, and Invited counts with progress bars

### 4. User Account Module (Additional Module 1)
The admin manages all user accounts from the Users tab:
- Add new users (name, email, password, role)
- View all registered users with their RSVP count
- Delete users (associated RSVPs are also removed)
- Role-based access control: admins access the admin dashboard, invitees access the RSVP page

### 5. RSVP Response Module (Additional Module 2)
Invitees see event cards on `rsvp.php` for events they have been invited to. Each card shows the event details and three response buttons:
- **Attending** (green) — User confirms attendance
- **Not Attending** (red) — User declines
- **Maybe** (amber) — User is uncertain
- **Pending** (blue badge) — User has been invited but has not yet responded

Responses are submitted via AJAX and saved to the `rsvp` table without page reload. SweetAlert toasts confirm the action.

### 6. Invitation Module
The admin selects one or more users using checkboxes in the Users tab, chooses an event from a dropdown, and clicks "Send Invites." The system inserts a `Pending` RSVP record for each selected user and event combination. Invited users see a "📩 You're Invited!" badge on the event card when they log in.

### 7. Attendance Module
From the Attendance tab, the admin sees all event cards with Present/Absent/Invited counts. Clicking "Mark Attendance" opens a modal listing all invited/responding users with checkboxes. The admin checks who was physically present and saves. Records are stored in the `attendance` table.

## Coding Structure

```
RSVP/
├── public/                     # Publicly accessible pages
│   ├── login.php               # Login page
│   ├── rsvp.php                # Invitee RSVP page
│   └── admin.php               # Admin dashboard
├── config/                     # Configuration files
│   ├── db_connect.php          # PDO database connection
│   └── session.php             # Session initialization
├── API/                        # Backend handlers
│   ├── login/
│   │   ├── login_handler.php   # Authenticates user, returns JSON
│   │   └── logout.php          # Destroys session, redirects
│   ├── rsvp/
│   │   └── update_rsvp.php     # AJAX handler for RSVP responses
│   └── admin/
│       ├── create_event.php    # Creates new event record
│       ├── update_event.php    # Updates event details
│       ├── delete_event.php    # Deletes event and RSVPs
│       ├── create_user.php     # Creates new user account
│       ├── delete_user.php     # Deletes user and RSVPs
│       ├── send_invites.php    # Creates Pending RSVP records
│       └── mark_attendance.php # Saves Present/Absent records
```

---

# CHAPTER 4: SYSTEM IMPLEMENTATION

## User Interface Design

### Login Page (`login.php`)
The login page features a centered card with an animated slide-up entrance. It includes email and password fields with floating labels, a password visibility toggle, client-side validation, and SweetAlert toast on successful login. The design uses a dark (`#111827`) button and Inter font for a clean, modern aesthetic.

### RSVP Page (`rsvp.php`)
The RSVP page is accessible to logged-in invitees. It features:
- A sticky dark navigation bar showing the user's name and number of confirmed RSVPs
- Event cards with color-coded border stripes indicating the user's RSVP status
- "📩 You're Invited!" badge for Pending invitations
- Three response buttons (Attending / Not Attending / Maybe) per event card
- Bottom toast notifications confirming RSVP submissions

### Admin Dashboard (`admin.php`)
The admin dashboard features a fixed dark sidebar with navigation tabs:
- **Dashboard** — Stat cards and analytics charts
- **Events** — Searchable event table with edit/delete actions and "New Event" button
- **RSVPs** — Table of all RSVP responses with user, event, response, and timestamp
- **Attendance** — Per-event attendance cards with Mark Attendance button
- **Users** — User management table with checkboxes for bulk invite sending

*(Insert screenshots of each page in this section)*

## System Features

### Feature 1: Secure Login with Role-Based Access
Users log in with their email and password. The system verifies credentials using `password_verify()` (bcrypt). Admins are redirected to `admin.php`; invitees are redirected to `rsvp.php`. Session variables (`$_SESSION['user_id']`, `$_SESSION['role']`) protect all pages.

### Feature 2: Event Management (CRUD)
The admin creates events through an animated modal. Events can be edited inline and deleted with a confirmation dialog. All changes are reflected immediately after page reload.

### Feature 3: User Management and Invitation System
The admin adds invitees from the Users tab. To invite users, the admin checks the desired users using checkboxes, selects the target event from a dropdown, and clicks "Send Invites." A SweetAlert confirmation dialog appears before submission. The system creates `Pending` RSVP records for each selected user.

### Feature 4: RSVP Response (AJAX)
Invitees respond to event invitations without page reload. JavaScript sends an AJAX POST request to the backend with the user ID, event ID, and selected response. The backend updates the `rsvp` table via PDO and returns JSON. The frontend updates the button states and badge text immediately.

### Feature 5: Mark Attendance
On event day, the admin opens the Mark Attendance modal from the Attendance tab. The modal lists all invited/attending users with checkboxes (pre-filled with any previously saved attendance). The admin checks present users and submits. The Attendance tab cards update with Present/Absent/Invited counts.

### Feature 6: Data Analytics Dashboard
The dashboard auto-calculates and displays:
- Total Events, Total RSVPs, Confirmed, Maybe/Pending counts
- Doughnut chart showing response distribution
- Bar chart showing RSVP count per event
- Per-event attendance summary with progress bars

---

# CHAPTER 5: CONCLUSION AND RECOMMENDATION

## Conclusion

The Event RSVP and Attendance Management System successfully achieved its objectives of providing a centralized, web-based platform for event organizers to manage invitations, RSVP responses, and physical attendance records.

The system replaced the need for manual tracking by offering a clean admin dashboard with real-time data, analytics charts, and role-based access. Invitees benefit from a simple, intuitive interface that allows them to respond to invitations with a single click, while receiving clear visual feedback through color-coded event cards and SweetAlert notifications.

All five proposed modules — CRUD, Search, Data Analytics, User Account, and RSVP Response — were successfully implemented, along with two additional modules (Invitation System and Attendance Marking) that further strengthen the system's completeness.

The use of PHP with PDO ensures secure database operations through prepared statements, while AJAX and SweetAlert provide a modern, responsive user experience without unnecessary page reloads.

## Recommendations

The following improvements are recommended for future development:

1. **Email Notification Integration** — Integrate a PHP mailing library (such as PHPMailer with Gmail SMTP) to automatically send invitation emails to users when they are invited to an event, eliminating the need for manual credential sharing.

2. **Forgot Password / Password Reset** — Add a password reset flow so users can recover access without admin intervention.

3. **QR Code Attendance Check-in** — Generate a unique QR code per invitee per event. On event day, the admin scans QR codes using a mobile device to automatically mark attendance, replacing the manual checkbox system.

4. **Export and Print Reports** — Add functionality to export attendance and RSVP reports as PDF or CSV files for official record-keeping.

5. **Mobile Responsiveness Enhancement** — While Bootstrap is used for layout, further optimization for mobile screen sizes (especially for the admin dashboard's sidebar) would improve usability on smartphones.

6. **Event Capacity Enforcement** — Implement automatic closing of RSVP submissions when the maximum number of Attending responses reaches the event's `max_attendees` limit.

---

## References

- Bootstrap Documentation. (2024). *Bootstrap 5.3.* https://getbootstrap.com/docs/5.3/
- SweetAlert2 Documentation. (2024). *SweetAlert2.* https://sweetalert2.github.io/
- Chart.js Documentation. (2024). *Chart.js v4.4.* https://www.chartjs.org/docs/latest/
- PHP Manual. (2024). *PDO — PHP Data Objects.* https://www.php.net/manual/en/book.pdo.php
- PHP Manual. (2024). *password_hash() and password_verify().* https://www.php.net/manual/en/function.password-hash.php
- MariaDB Documentation. (2024). *MariaDB Server Documentation.* https://mariadb.com/kb/en/documentation/

---

## APPENDICES

### Appendix A: Database Structure (SQL)
```sql
CREATE TABLE users (
    user_id    INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    email      VARCHAR(100) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    role       ENUM('admin','invitee') NOT NULL DEFAULT 'invitee',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE events (
    event_id      INT AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(150) NOT NULL,
    description   TEXT,
    date          DATE NOT NULL,
    time          TIME NOT NULL,
    location      VARCHAR(150),
    created_by    INT NOT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status        ENUM('active','upcoming','completed') NOT NULL DEFAULT 'upcoming',
    max_attendees INT NOT NULL DEFAULT 100,
    FOREIGN KEY (created_by) REFERENCES users(user_id)
);

CREATE TABLE rsvp (
    rsvp_id      INT AUTO_INCREMENT PRIMARY KEY,
    event_id     INT NOT NULL,
    user_id      INT NOT NULL,
    response     ENUM('Attending','Not Attending','Maybe','Pending') NOT NULL DEFAULT 'Pending',
    responded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_rsvp (event_id, user_id),
    FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)  REFERENCES users(user_id)  ON DELETE CASCADE
);

CREATE TABLE attendance (
    attendance_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL,
    event_id      INT NOT NULL,
    status        ENUM('Present','Absent') DEFAULT 'Present',
    marked_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_attendance (user_id, event_id),
    FOREIGN KEY (user_id)  REFERENCES users(user_id)  ON DELETE CASCADE,
    FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE
);
```

### Appendix B: Key Source Code Snippets

*(Insert key PHP and JavaScript code snippets here — login handler, RSVP AJAX handler, attendance handler)*

### Appendix C: System Screenshots

*(Insert screenshots of login page, RSVP page, admin dashboard tabs — Dashboard, Events, RSVPs, Attendance, Users)*

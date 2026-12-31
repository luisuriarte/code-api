# Operations operator manual - Commercial operations

**Date:** 2026-12-28  
**Audience:** internal Operations staff with an account enabled in the site Administration panel and assigned commercial permissions.  
**Entry site:** `https://med.origen.ar` → top-right **Management** button → **Admin sign in** screen → in the side menu, **Operations** option.  
**Evidence:** `CommercialOperationsController.php`, `src/Commercial/{ServiceRequestLifecycle,CommercialLinkService,InvoiceNinjaClientProvisioner}.php`, Operations `commercial` views, `Rbac.php`, `fase3_comercial_permisos.sql`, `README-ENV.md`.

> **How to use this manual:** each screenshot is indicated in parentheses in the corresponding step (**Captura OPS-NN**): screen, what should be visible, and suggested caption. Always show the visible URL in the browser address bar and the screen heading, without typing technical paths: reach it using the buttons and menus indicated. Use a test environment or fictitious data; cover tax IDs, personal emails, tokens, and keys. For approvals, capture the state **before** and **after**.

## 1. Area entry, permissions, and flow separation

1. Open `https://med.origen.ar` and click the **Management** button at the top right.
2. On the **Admin sign in** screen, enter your **Email** and **Password**, and click **Sign in**. If you don't remember the password, use the **Forgot my password** link and follow the reset email (one-time link).
3. Once inside the panel, in the left side menu click **Operations** (below **Admin dashboard** and above **UVR management**). If you don't see **Operations**, your account does not have the `commercial.link.read` permission.
4. If your user belongs to more than one internal organization, you will see a context dropdown in the top bar next to the **Switch** button: choose the corresponding organization before operating.

When entering **Operations**, the side brand changes to **Operations** and the menu offers three options:

- **Commercial:** links between technical organizations and Invoice Ninja clients (`commercial.link.read`).
- **Service requests:** inbox of authenticated commercial requests (`commercial.request.review`).
- **Admin dashboard:** returns to the general catalog and collaborator management panel.

**Exact permissions (important):**

| Permission | What it enables |
|---|---|
| `commercial.link.read` | View **Commercial**, open an organization record, and click **Look up clients** in Invoice Ninja. Not enough to save changes. |
| `commercial.link.manage` | **Save tax ID**, **Link manually**, **Unlink**, and **Resolve** pending matches. Forms may be visible on screen, but if the user has read-only access the server rejects submission with an access denied error. |
| `commercial.request.review` | View **Service requests**, open the detail and **PDF preview**, **Change status**, **Request information**, and save **Internal note**. |

All three permissions are granted by default to the **Super administrator** role (`superadmin`). A collaborator with usual editorial roles (**Collaborator**, **Editor**, **Reviewer**, **Publisher**, **Catalog administrator**) **does not** enter Operations unless an administrator assigns those permissions in the database. Permission is always validated on the server.

**Flow separation:**

- **Managed here:** commercial requests from users already authenticated in the Client Portal (`os_customer.service_request`, with `SR-...` reference), submitted from **Client Portal → My services**.
- **Not shown here:** public requests without an account (`os_customer.public_service_request`), including API demo requests. Their follow-up is in §6.
- **This area does not manage clients or collections:** Invoice Ninja (`https://gestion.origen.ar`) is the commercial source of truth. Operations only looks up, stores the opaque identifier of the linked client, decides matches, and reviews requests: it does not copy prices, invoices, or payments.
- **Automatic client creation in Invoice Ninja on approval:** it is **off by default** (`INVOICE_NINJA_WRITE_ENABLED=false`, see §5).

---

## 2. Commercial links panel (**Commercial** menu)

From **Operations**, click **Commercial** in the side menu. The **Commercial identity and links** screen opens, with the explanatory text "Invoice Ninja is the commercial source of truth..." and a **Read-only mode** badge indicating whether the connector is in **Read-only HTTP** or **Simulation (no HTTP calls)**.

1. In **Search technical organization**, type the name or part of the legal name and click **Search**.
2. In the **Technical organizations** table, review the **Organization**, **Tax ID / fiscal key**, **Status**, and **Actions** columns. To open the record, click the **Details** link in the **Actions** column.
3. Below is the **Pending matches** card (columns `#`, **Organization**, **Reason**, and **Actions**). If there are cases, the **Resolve** link takes you directly to that organization's record.

(**Captura OPS-01**: **Commercial** screen ("Commercial identity and links") inside the **Operations** area; show the Operations side menu, the heading with the Read-only mode badge, the **Search technical organization** search box, and the **Technical organizations** table with its columns and **Details** links; suggested caption: *«Internal Operations area, Commercial option: Client Portal technical organizations and their commercial link status.»*; cover real tax IDs)

### 2.1 Organization record and link with Invoice Ninja

When you click **Details** on an organization, **Commercial organization detail** opens. At the top, the heading shows the organization name, **Tax ID / fiscal key**, **Status**, and **Linked client** (the opaque Invoice Ninja client identifier, or the **No active link** label).

1. **Review or correct the fiscal key (requires `commercial.link.manage`):** in the **CUIT, CUIL or fiscal key** card, complete the number, choose the **Identifier type** (**Argentine CUIT**, **Argentine CUIL**, **Foreign identifier**, or **Unverified** - CUIT and CUIL validate the check digit; email never identifies the client) and write a required **Reason**. Click **Save tax ID**.
2. **Search in Invoice Ninja (requires `commercial.link.read`):** in the **Search client in Invoice Ninja** card, verify the **CUIT, CUIL or fiscal key** and **Legal name in Invoice Ninja** fields, add **Additional emails** if needed, and click **Look up clients**. The search only looks up: it does not create or modify clients in Invoice Ninja.
3. Review the **Candidates** table that appears below (Invoice Ninja client ID, the **Reason** it matched, and the candidate's fiscal identifier).
4. **Link manually (requires `commercial.link.manage`):** if the organization does not yet have an active link, complete in the **Link manually** card the chosen **Invoice Ninja client ID**, the **Reason** (`manual`, `tax_id`, `legal_name`, or `contact`), the **Confidence** (`manual`, `probable`, or `exact`), and a **Reason**. Click **Link manually**. Verify that the heading now shows **Linked client**.
5. If an active link already exists and is wrong, instead of the create form the **Unlink** card appears: write the **Unlink reason** and click **Unlink** before linking again.

At the bottom of the record, **Commercial history** and **Technical commercial audit** record each operation with date, operation, actor, and result.

(**Captura OPS-02**: organization record opened from **Commercial**, after clicking **Look up clients**; show the heading with the name and **No active link** or **Linked client** status, the **Candidates** table, and the **Link manually** card with its fields and button; suggested caption: *«Link between the technical organization and the Invoice Ninja client: only the opaque identifier is linked, never prices or invoices.»*; cover real tax IDs and emails)

### 2.2 Human resolution of ambiguous matches

When the system detects more than one plausible candidate (`needs_review`), it **does not create or link anything on its own**: it leaves the case pending for a human decision. It appears in **Commercial → Pending matches** and inside the organization record.

1. From **Commercial**, in the **Pending matches** table click **Resolve** on the case row (or open the organization **Details** and scroll down to the **Pending matches** card).
2. Compare the match reason (`match_reason`) and the candidate list with the legal name and fiscal key. If you need more information, use **Search client in Invoice Ninja** on the same record.
3. In the case form, choose the **Decision**:
   - `approved`: links the organization to the **Invoice Ninja client ID** you enter (or to the suggested candidate if the field keeps that reference value; complete it explicitly to avoid mistakes). It does not work if the organization already has an active link or if that client is already actively linked to another organization.
   - `rejected`: closes the case as rejected **without** linking.
   - `discarded`: discards the match **without** linking.
4. Complete the **Resolution note** explaining the criterion and click **Resolve**. Confirm the result in the record heading (**Linked client** or **No active link**) and in **Commercial history**.

(**Captura OPS-03**: **Pending matches** card inside an organization record in **Commercial**; show the case number, reason, suggested candidates list, and the form with **Decision**, **Invoice Ninja client ID**, **Resolution note**, and **Resolve** button; suggested caption: *«Human resolution of ambiguous matches: no doubtful match creates or links a client without an explicit decision.»*; cover sensitive real identifiers if applicable)

---

## 3. Commercial requests inbox

From the side menu in the **Operations** area, click **Service requests** (requires `commercial.request.review`). The **Service requests** screen opens.

1. In **Status** choose a specific status or leave **All**. Filter values are shown as their literal English code (`submitted`, `under_review`, `additional_information_required`, `approved`, `rejected`, `cancelled`).
2. In the **Organization** field you can enter the organization's internal numeric identifier to narrow the search (leave it empty for all). Click **Filter**.
3. The table shows the **Identifier** (`SR-...` reference), **Organization**, **Status**, **Services** (number of requested items), **Created**, and **Actions** columns.
4. Click **Details** in the **Actions** column of the row to open the request.

(**Captura OPS-04**: **Service requests** inbox from the Operations menu; show the **Status** filter expanded with its options, the **Organization** filter, the **Filter** button, and the table with reference, organization, status, number of services, date, and **Details** link; suggested caption: *«Inbox of authenticated commercial requests submitted from the Client Portal, with filters by status and organization.»*)

### 3.1 Statuses and transitions (`src/Commercial/ServiceRequestLifecycle.php`)

In the Operations interface the status is shown as a **literal English code** (not translated), both in the list and in the detail badge. In the Client Portal, by contrast, the client sees the translated label: `submitted` = Submitted, `under_review` = Under review, `additional_information_required` = Additional information required, `approved` = Approved, `rejected` = Rejected, and `cancelled` = Cancelled.

| Current status (literal in Operations) | Meaning | Allowed transitions |
|---|---|---|
| `submitted` | Newly submitted by the client | `under_review`, `additional_information_required`, `rejected`, `cancelled` |
| `under_review` | Under internal review | `additional_information_required`, `approved`, `rejected`, `cancelled` |
| `additional_information_required` | Information was requested from the client | `under_review`, `approved`, `rejected`, `cancelled` |
| `approved` | Commercially approved (terminal) | none |
| `rejected` | Rejected (terminal) | none |
| `cancelled` | Cancelled (terminal) | none |

For records created before migration V12.002, reading automatically normalizes `received` → `submitted`, `needs_info` → `additional_information_required`, and `converted` → `approved`. The **Change status** form selector only offers valid transitions from the current status: an attempt outside that list is rejected by the server and does not alter the history.

---

## 4. Detail, PDF, and actions on the request

### 4.1 Request detail

When you click **Details** in the inbox, the screen opens with the reference (`SR-...`) as the title, the literal status badge, and the **PDF preview** button at the top right.

At the top you can see the cards with:

- **Organization** and **Requester** (data of the person who submitted the request).
- **Linked client:** opaque client identifier in Invoice Ninja or the **No active link** label.
- **Resolution:** resolution note entered in decisions (if any).
- **Services:** list of requested services with their code and name; when product information is available it shows the price, and when it is not available it shows **Price on request**. Below there is the note "Generated from Origen Salud... this document is not an invoice".

Below are the action cards (**Change status**, **Request information**, **Internal note**) and the **Request history** table with recorded events. If the client answered an information request, their text appears in **Client response**.

(**Captura OPS-05**: detail of a request opened from the **Service requests** inbox; show the `SR-...` reference as title, the literal status badge, the **PDF preview** button, the organization, requester, linked client blocks, and the requested services table; suggested caption: *«Commercial request detail: organization, requester, Invoice Ninja link, status, and requested services.»*; cover real personal data)

### 4.2 PDF preview

1. At the top of the request detail, click **PDF preview**.
2. It opens in a **new browser tab** with the same session and the same permission (`commercial.request.review`). If the session expired, you will be asked to sign in again first.
3. The PDF serves as support or commercial communication, but its footer explicitly states that it **is not an invoice** and that prices and descriptions come from Invoice Ninja.

(**Captura OPS-06**: first page of the PDF opened from the **PDF preview** button, in the browser preview; show in the browser bar the visible URL of the document and in the PDF the reference, the organization, the services, and the clarification legend stating it is not an invoice; suggested caption: *«PDF preview of the commercial request for internal support: it is a management document and not an invoice.»*; cover tax ID, real amounts if not fictitious, and personal data)

### 4.3 Status change

In the **Change status** card of the detail:

1. In the **Status** selector choose one of the transitions offered by the list (it only shows valid destinations).
2. In **Reason** write the reason code or short text (maximum 64 characters).
3. In **Visibility** choose **Internal note** (only internal staff can see it) or **Message visible to client** (the client sees it in their Client Portal history).
4. In **Resolution** write the explanatory note for the client or the closure (up to 2000 characters; it is advisable to complete it when approving or rejecting).
5. Click the **Change status** button and verify the new value in the heading badge and the event added at the end of **Request history**.

(**Captura OPS-07**: **Change status** card in a request detail, opened from **Service requests**; show the **Status** dropdown with allowed transitions, the **Reason**, **Visibility** with the **Message visible to client** option, **Resolution**, and the **Change status** button; suggested caption: *«Governed status change: the form only offers valid transitions and records visibility, reason, and resolution.»*)

### 4.4 Information request and internal note

These are two different cards in the detail, both with `commercial.request.review`:

- **Request information:** used to ask the client for data. Write the specific requirement in the **Requested information** field (required, up to 2000 characters) and click **Send request**. The request automatically moves to `additional_information_required` status. The client sees it in **Client Portal → My services → Requests**, opens the detail, and answers in **Your response** with the **Send response** button; that response is visible to Operations in **Client response**.
- **Internal note:** used to leave internal agreements, for example the conversation number with Billing or the phone confirmation with the client. Write the text and click **Save note**. **It is never shown to the client:** in the Client Portal only the legend "Internal notes are not visible here." appears.

Review the visibility/event type column in **Request history** after saving to confirm that one message was saved as internal and another as visible to the client as intended.

(**Captura OPS-08**: **Request information** card in a request detail opened from **Service requests**; show the **Requested information** field completed with a non-sensitive example text and the **Send request** button, with the adjacent **Change status** card out of focus; suggested caption: *«Request for information from the client: when sent, the request moves to Additional information required until the client responds.»*; do not include real personal data)

> **Reminder about `OPS-08`:** the screenshot focuses on the **Request information** card. The **Internal note** card is just below in the same actions column and uses the same form pattern (text + **Save note** button), but its effect is private.

---

## 5. Approval and `INVOICE_NINJA_WRITE_ENABLED` safety rule

When a request is moved to `approved` from **Change status**, in addition to recording the local approval the system tries to ensure the link with Invoice Ninja (`CommercialLinkService::ensureClientForOrganization()`).

**Core rule (fail-closed):** the `INVOICE_NINJA_WRITE_ENABLED` environment variable is **`false` by default**. With that value set to `false`:

- **No call** is made to Invoice Ninja (not even a lookup) and the provisioner returns the skipped result (`skipped` / `write_disabled`).
- No client is created and no row is written to the links table by that automatic path.
- **The local approval is NOT rolled back:** the change to `approved` remains saved, the client sees it as **Approved**, and the team sees the success message. This is expected behavior, not a UI failure.

If the variable is set to `true` (only by explicit decision of the technical and functional owner), the possible outcomes are:

| Result | When it happens | Effect |
|---|---|---|
| `already_linked` | The organization already has an active link | Reuses the existing linked client; creates nothing |
| `linked` | Exact match (`exact` / `exact_match` by tax ID, legal name, or contact) | Links to that existing client |
| `created` | It does not exist and creation is enabled (`client_created`) | Creates the client in Invoice Ninja with name and tax number only |
| `needs_review` | Ambiguous match | Does not create or link; generates a pending case in **Pending matches** (§2.2) |
| `skipped` | Gate is off (`write_disabled`) | Does not call Invoice Ninja; local approval remains in effect |
| `error` | Missing legal name (`legal_name_required`), invalid reference, transport error, etc. | Does not write to Invoice Ninja; leaves an audit trail and local approval remains in effect |

In no case are amounts, invoices, payments, or quotes sent or copied.

### Recommended sequence to approve without surprises

1. **Previous step (in the commercial record):** from the side menu click **Commercial**, search for the organization and click **Details**. Check whether the heading already shows **Linked client** or says **No active link**. If it is unlinked, the cleanest approach is to link it manually first (§2.1) so the approval reuses the link and does not depend on automatic creation. If `INVOICE_NINJA_WRITE_ENABLED` is `false` and you have not linked it yet, coordinate the creation in `https://gestion.origen.ar` and the link with Billing (Billing manual `COB` and §5 of `COB`). Go back to **Service requests** → request **Details** and capture the previous state.

(**Captura OPS-09**: top part of the request detail **before** approving it, with `under_review` or `submitted` status and the **Linked client** block visible; show reference, previous status badge, **Linked client** block with opaque ID or **No active link**, and requested services; suggested caption: *«Request state before approval and Invoice Ninja link situation at that moment.»*)

2. **Approve:** in the **Change status** card choose `approved` in **Status**, complete **Reason** (for example `commercial_approved`, no spaces or long special characters), choose **Visibility** = **Message visible to client** if you want the reason to be visible to the client, write the **Resolution** with the communicated conditions, and click **Change status**.
3. **Verify after:** confirm that the top badge now says `approved`, that the event appeared in **Request history**, and what appears in **Linked client**. Remember: if the gate is off, not seeing a new client in Invoice Ninja is expected - the link is resolved manually from the organization record (§2.1). Approving also does not enable any technical access or API key: that is done separately in the Client Portal (contract, manual payment verification, and enablement by superadmin, then credential by user with **Technical administrator** role).

(**Captura OPS-10**: detail of the same request **after** clicking **Change status** with approval; show the `approved` badge in the heading and the corresponding event in **Request history** with previous and new status; suggested caption: *«Request approved locally: the commercial approval is audited and does not roll back even if automatic writing to Invoice Ninja is disabled.»*)

---

## 6. Public requests and API demos (no web inbox in Operations)

Requests submitted from the site's public forms (for example from the top **Services** or **Request access** menu, which issue the 10-day API demo with `org_demo_...` key) are stored in `os_customer.public_service_request` and `os_customer.public_service_request_item`, and demo credentials in `public.api_trial_clients`. **They do not go through the Operations "Service requests" inbox.**

To follow them up internally without touching the production database:

- **By WhatsApp:** if operational notifications are enabled, a message arrives with the format `Nueva solicitud de servicios (<reference>) [DEMO 10D EMITIDA]`. The `[DEMO 10D EMITIDA]` mark indicates that the demo key was issued correctly and sent in a single email to the requester.
- **By the requester's access email:** the client receives a single email with subject `Origen Salud - Acceso API Demo (10 días) [SR-...]` containing the key, expiration (10 days), and usage limits.
- **Technical query in a test environment:** read-only (`SELECT`) on `os_customer.public_service_request` to cross-reference reference, email, date, and items. **Never execute write SQL in production** and never to "simulate" statuses of a public request.

(**Captura OPS-11**: operational WhatsApp message for a demo request in an internal test chat, where the initial new-service-request legend, a fictitious `SR-...` reference, and the `DEMO 10D EMITIDA` mark can be read; suggested caption: *«Operational notification of an issued API demo: public requests are followed up by internal notice and email, not in the Operations inbox.»*; cover phone number, name, and real email)

---

## 7. Common issues

| Symptom | Likely cause | What to do from the interface |
|---|---|---|
| The **Operations** option does not appear in the side menu | The account does not have `commercial.link.read` (or is in a different internal organization context) | Check the context dropdown in the top bar and click **Switch**; if it still does not appear, ask an internal administrator to assign the permission |
| **Service requests** does not appear in the Operations menu | Missing `commercial.request.review` | Ask the administrator to enable the review permission |
| The **Link manually** or **Save tax ID** forms are visible, but submitting gives access denied | The user has `commercial.link.read` but not `commercial.link.manage` | Ask whoever manages internal permissions for `commercial.link.manage`; meanwhile, note the case so a user with management access can resolve it |
| The **Status** selector does not offer `approved` | The request is in `submitted` (it must first go through `under_review` or `additional_information_required`) or is already in a terminal status | Move first to `under_review` with a reason, then evaluate `approved`; if it is terminal (`approved`, `rejected`, `cancelled`), it cannot be reopened |
| Approved but the client was not created in Invoice Ninja | `INVOICE_NINJA_WRITE_ENABLED=false` (default value) | This is expected: the local approval was already saved. Link from **Commercial** → organization **Details** or coordinate with Billing |
| A match appears in **Pending matches** | Multiple candidates or incomplete fiscal data | Resolve from the record (§2.2) without creating duplicates in `https://gestion.origen.ar` |
| The client says they answered information and it is still "Additional information required" | The client sent the response, but the request did not change status automatically | Open the detail, read **Client response**, and use **Change status** to move to `under_review` (review) or `approved` as appropriate |
| I can't find the request by `SR-...` reference in the inbox | It is a public web/demo request (`public_service_request`), not authenticated | Check the WhatsApp notification or the reference email (§6) |
| Expired session (CSRF) message when submitting a form | The screen was left open too long or the session expired | Sign in again from `https://med.origen.ar` → **Management**, then repeat the action from **Operations** without reloading old forms |

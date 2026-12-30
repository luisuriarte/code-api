# Client manual — Client portal

**Date:** 2026-12-28  
**Audience:** users of a client organization (organization owner, organization administrator, technical administrator, developer or viewer, according to the assigned role).  
**Entry site:** `https://med.origen.ar` → **Client Portal** button at the top right → **Sign in to the client portal** sign-in screen (or, if you already have an active session, the portal sidebar menu).  
**Evidence:** client portal views and sidebar menu, and the client portal's `messages.en.yaml` translations.

> **How to use this manual and privacy rule:** each screenshot is indicated in parentheses in the corresponding step (**Captura CLI-NN**): screen, what should be visible and suggested caption. In the photo, always show the browser's visible URL and the screen header, but navigate using only the indicated buttons and menus (there is no need to type routes). Never capture passwords, invitation or reset tokens or complete API keys. In credential screenshots, the newly generated key must appear **covered or masked** (for example, only the first 4 characters visible followed by asterisks). For training, prefer a test environment or fictitious data.

---

## 1. Access and account

### 1.1 Sign-up by invitation (no self-registration)

1. Ask someone in your organization with invitation permission (the owner with role `organization_owner` or a member with role `organization_admin` —Organization administrator—) to sign in to the client portal and go to **Users and permissions** to send you an invitation from **Invite member**.
2. You receive an email with an invitation link to the client portal. The link has an expiration date and can be used only once.
3. Open that link in your browser: the client portal's **Accept invitation** screen opens. The card reads "You were invited to join %organization%." with the organization's name and the **Invited email**.
4. Fill in **Full name** and **New password** (minimum 12 characters) and click **Accept invitation**.
5. The system creates your user, assigns the invitation's role, marks the invitation as accepted and records an audit entry. **It does not sign you in automatically:** it takes you to the sign-in screen with the notice "Invitation accepted. Sign in with your password." Sign in with your email and the password you just created (§1.2).

(**Captura CLI-01**: client portal **Accept invitation** screen opened from the email link; show the **Accept invitation** title, the text with the inviting organization and the invited email, the empty **Full name** and **New password** fields or with their contents hidden, and the **Accept invitation** button; suggested caption: *«Accepting a client portal invitation: the user sets their name and a password of at least 12 characters.»*; hide the token from the URL if desired and cover the invited person's real email)

### 1.2 Sign in

1. Go to the homepage of `https://med.origen.ar` and click the **Client Portal** button at the top right.
2. The client portal opens. If you have not signed in yet, you will see the **Sign in to the client portal** screen directly; if you already opened a public view of the portal without a session, click the **Sign in** button/link at the top right (on small screens it is inside the drop-down menu).
3. Fill in **Email** and **Password** and click **Sign in** (on the sign-in screen the button says **Sign in**; **Sign in** is also the header link that takes you to that screen). There is a limit on attempts: if they fail, a generic error message is shown.
4. If you forgot your password, click the **Forgot password** link below the form (§1.3).

(**Captura CLI-02**: client portal **Sign in to the client portal** screen; show the title, the **Email** and **Password** fields with the password empty, the **Sign in** button, the **Forgot password** link and the browser's visible URL; suggested caption: *«Sign in screen for the Origen Salud client portal.»*)

### 1.3 Forgot password and reset

1. On the **Sign in to the client portal** screen, click **Forgot password**. The **Reset password** screen opens.
2. Enter your address in **Email** and click **Send link**. For security, the response is always generic: "If the account exists, we sent an email with password recovery instructions." (it does not confirm whether the email is registered).
3. If the user exists, an email arrives with a single-use reset link. Open it: the **New password** screen opens. Enter the new password (minimum 12 characters) in the **New password** field and click **Save password**.
4. When finished, the notice "Password updated. Please sign in again." appears and you can return to **Sign in to the client portal** (if needed, from `https://med.origen.ar` → **Client Portal**).

(**Captura CLI-03**: client portal **Reset password** screen opened from the **Forgot password** link; show the **Reset password** title, the **Email** field with a fictitious email address and the **Send link** button; suggested caption: *«Password recovery: the portal sends a single-use link to the registered email without revealing whether the account exists.»*)

### 1.4 Sign out

- In the top-right header of the client portal, click the **Sign out** button (on small screens it is inside the three-line icon drop-down menu). It signs you out of the portal and returns to the portal's public view.

---

## 2. Home and organization

### 2.1 Home

- After signing in (or by clicking **Home** in the sidebar menu), the portal's main screen opens with the active organization and the menu of sections available for your role.

(**Captura CLI-04**: client portal **Home** screen after signing in; show the sidebar menu with the options visible to the user, the active organization and the main welcome content; suggested caption: *«Client portal Home: active organization and available access according to the user's role.»*; cover real email addresses)

### 2.2 My organization

1. In the left sidebar menu, click **My organization**. The **Organization details** screen opens.
2. At the top you see read-only cards with **Legal name**, **Display name**, **Tax identifier** and **Country**.
3. If your role has edit permission (`org.update`, held by `organization_owner` and `organization_admin`), you will see the **Update details** form: you can modify **Legal name** (required), **Display name** and **Tax identifier** and click **Save**.
4. Further down, if you belong to more than one organization, there is the **Available organizations** block: each organization has a button to switch to using it as active. Click that button to change the context you are working in (services, credentials, etc.).
5. **Important:** **no new organization is created** from this screen. The **Organizations** option in the internal administration panel (`https://med.origen.ar` → **Management** button) creates editorial collaborator organizations, not clients. The initial creation of a client organization is performed by Origen Salud in an authorized manner.

(**Captura CLI-05**: **Organization details** screen opened from **My organization**; show the details cards, the **Update details** form with the **Save** button if the role allows it, and the **Available organizations** section if the user belongs to more than one; suggested caption: *«Client organization details and active organization selection; initial setup is performed by Origen Salud.»*; cover real tax identifiers)

---

## 3. Users and permissions

Requires member read permission (`member.read`, present in `organization_owner`, `organization_admin`, `technical_admin` and `developer`). To invite, change roles or revoke, you also need the corresponding permission (`member.invite`, `member.update`, `member.revoke`), which in the standard matrix only `organization_owner` and `organization_admin` have.

1. In the left sidebar menu, click **Users and permissions**.
2. In the members table you see the columns **Email**, **Full name**, **Role**, **Status** and **Actions**. **Role** shows the role code (for example `organization_owner`, `organization_admin`, `technical_admin`, `developer` or `viewer`).
3. To **invite someone** (if you have `member.invite`), use the **Invite member** block:
   - Fill in **Email**.
   - In the **Role** selector, choose one of the assignable options: `organization_admin` (**Organization administrator**), `technical_admin` (**Technical administrator**), `developer` (**Developer**) or `viewer` (**Viewer**).
   - Click **Invite member**. The invitation is recorded and the email is sent to the invitee.
4. To **change a member's role** (with `member.update`): in their row select the new role in the selector and click **Save role**.
5. To **revoke a member's access** (with `member.revoke`): click **Revoke** in their row. For system protection you cannot change the role or revoke the primary owner (the **Role** badge literally displays the `organization_owner` code), nor act on yourself through those actions.
6. The **Invitations** table (columns **Email**, **Role**, **Status**, **Expires**) shows the invitations sent and their status, but **has no resend button** on this screen: if it expired or sending failed, invite again using the **Invite member** form as the system allows, or contact support.

**What each standard role can do in practice (useful summary):**

| Portal role | Usual label | Invites users | Requests services | Sees **API credentials** and what they can do there |
|---|---|---|---|---|
| `organization_owner` | Organization owner | Yes | Yes | **Does not see** the item in the menu |
| `organization_admin` | Organization administrator | Yes | Yes | **Does not see** the item in the menu |
| `technical_admin` | Technical administrator | No | No | **Yes**: can view and **create**, **rotate** and **revoke** credentials |
| `developer` | Developer | No | No | **Yes**: can only view the table (cannot create, rotate or revoke) |
| `viewer` | Viewer | No | No | **Does not see** the item in the menu |

(**Captura CLI-06**: client portal **Users and permissions** screen opened with an `organization_owner` or `organization_admin` account; show the members table with their roles, the **Invite member** form with the **Email** and **Role** fields and its button, and the **Invitations** table; suggested caption: *«Client portal Users and permissions: inviting members, changing roles and revoking access according to permissions.»*; cover real email addresses)

---

## 4. Service Request

### 4.1 Create a request

1. In the left sidebar menu, click **My services** (opens the **Services and entitlements** screen). Creating requests requires the `service.request` permission (held by `organization_owner` and `organization_admin`).
2. At the top you see **Commercial models** (with the models **Published price**, **Starting from** and **Custom quote**) and the **Verified catalog** block, which lists the available services with their code and name. That catalog is informational/technical: commercial products and prices are managed in Invoice Ninja and are not copied onto this screen.
3. In the **Request services** block (subtitle: "A request does not grant access. Human review is required.") select the services you need in the corresponding checkboxes.
4. Write an optional note in **Note** and click **Submit request**. When finished, a confirmation message appears with the reference (`SR-...`).

(**Captura CLI-07**: **Services and entitlements** screen opened from **My services**, showing the **Verified catalog** section and the **Request services** block; show the service checkboxes, the **Note** field and the **Submit request** button; suggested caption: *«Requesting services from the client portal: requires human review and does not grant access on its own.»*)

### 4.2 Tracking, response and cancellation

1. On the same **My services** screen, scroll down to the **Requests** table (columns for identifier/reference, status and date according to the listing) and open the detail of the request you want to track.
2. The **Request detail** screen opens, with the notice "Commercial approval does not grant technical access or imply a paid invoice." and the **Requested services** block with the requested items.
3. Check the **Status**:
   - `submitted` → **Submitted**
   - `under_review` → **Under review**
   - `additional_information_required` → **Additional information required**
   - `approved` → **Approved**
   - `rejected` → **Rejected**
   - `cancelled` → **Cancelled**
   - (Older historical records may also show the labels **Received**, **Needs information** or **Converted**.)
4. **If you are asked for information:** when the status is **Additional information required**, the **Information requested** block appears with Operations' question. Write your text in **Your answer** and click **Send answer**. After submission, Operations reviews your answer and moves the request to review or to a decision.
5. **If you need to cancel:** while the request is in a cancellable status, use the **Cancel request** button and confirm with **Confirm cancellation**.
6. In the **History** block you see the chronological events. Internal notes from the Operations team are not shown: the legend "Internal notes are not visible here." appears.

(**Captura CLI-08**: **Request detail** screen opened from the **Requests** table in **My services**, with the request in **Additional information required** status to show the response action; show the reference, the status, **Requested services**, the **Information requested** block with the **Your answer** field and the **Send answer** button, and the beginning of the history; suggested caption: *«Detail of a service request: translated status, requested services and reply to information requested.»*)

---

## 5. API credentials

This section depends on specific credential permissions (`credential.read`, `credential.create`, `credential.rotate`, `credential.revoke`), **not** on being a superadministrator or the organization's owner:

- For **API credentials** to appear in the sidebar menu you need `credential.read`. In the standard roles, **Technical administrator** (`technical_admin`) and **Developer** (`developer`) have it. Neither `organization_owner` nor `organization_admin` see this item unless they have another permission granted.
- To **create, rotate or revoke** you need `credential.create`, `credential.rotate` or `credential.revoke`, respectively. Among the standard roles, **only the `technical_admin` (Technical administrator) role** has them. A user with the **Developer** role can sign in and view the table but has no modification buttons.

**Steps with a `technical_admin` (Technical administrator) user:**

1. Sign in to the portal from `https://med.origen.ar` → **Client Portal** (if you do not have a session yet, sign in with **Email**, **Password** and the **Sign in** button).
2. In the left sidebar menu, click **API credentials**. The **API credentials** screen opens.
3. Verify that the correct organization is shown at the top (the credential automatically takes the **active organization's** name as the institution; if you have several, switch first from **My organization**).
4. To **create a credential** (with `credential.create`): click **Create credential** (next to the explanation "A new key is created using the active organization's name."). The system generates a random secret of **64 hexadecimal characters** (it does not start with `org_`).
5. The **Generated key** block appears at the top with the **API key** label and the notice "Copy this key now: it is shown once and cannot be retrieved again. Rotate the credential to obtain a new one." **Copy it and save it in a secure manager before navigating to another screen or reloading:** as protection against double submission, the response does not keep the secret to display it again.
6. In the **Organization credentials** table you see your credentials with the columns **ID** (internal number with `#`), **Institution**, **Status** (**Active** or **Revoked**), **Created**, **Rotated**, **Revoked** and **Actions** (with the **Rotate** and **Revoke** buttons when you have permission and the credential is active). The table **does not show the secret or its prefix**.
7. Regarding secret storage: depending on the server configuration (`ApiKeyHash::enabled()` and the hash migration applied), the system stores only the prefix and peppered hash, or the value in legacy format with a visible notice of limitations on the same screen. In **both cases**, the interface **never shows the full key again** after the creation or rotation screen: if you lose it, use **Rotate** to generate a new one and invalidate the previous one.
8. **Rotate:** click **Rotate** in the row of the active credential you want to renew. A new 64-character hex secret is generated and shown **only once** in the **Generated key** block; the previous one stops working according to the server's rotation logic.
9. **Revoke:** click **Revoke** in the corresponding row. The status changes to **Revoked** and the key is no longer accepted.

> **Important about the public demo:** the `org_demo_...` keys sent by email from the site's public Service Request **are not** the keys from this screen: they are 10-day test keys managed separately. The credentials in this section are 64 hexadecimal characters and additionally require the organization to have the service's active technical entitlement in order to consume the API (see the administrative manual).

(**Captura CLI-09**: **API credentials** screen opened from **API credentials** in the sidebar menu with a **Technical administrator** user; show the **Create credential** button with its explanatory text and the **Organization credentials** table with columns **ID**, **Institution**, **Status**, **Created**, **Rotated**, **Revoked**, and the **Rotate** and **Revoke** buttons; suggested caption: *«Client portal API credentials screen: visible to roles with credential read permission; only the technical administrator creates, rotates and revokes.»*)

(**Captura CLI-10**: **Generated key** block that appears at the top of the **API credentials** screen immediately after clicking **Create credential**; show the **Generated key** title, the notice that the key is shown only once and the **API key** label, with the key itself **covered or hidden** for documentation purposes; suggested caption: *«The generated key is shown only once when created or rotated: copy and save it before leaving.»*; always hide the complete key)

---

## 6. Billing and payments

Billing access is obtained from the left sidebar menu by clicking **Billing and payments**, which triggers a direct action in a new tab:

1. If the organization is actively linked to an Invoice Ninja client and that link allows obtaining a direct access link, the portal **redirects directly to Invoice Ninja's native billing portal** in the new tab (without asking for a password again in Invoice Ninja). Invoices, receipts and payments are managed there (commercial source: `https://gestion.origen.ar`).
2. If **no** direct link is available (for example, the organization is not linked yet, the query fails or the company in Invoice Ninja requires a username and password), the portal instead shows the internal **Billing and payments** screen with the corresponding explanatory text (for example, the notice that the portal requires a username and password) and the **Open billing portal** button.
3. That button also opens the general billing portal address in a new tab, without forwarding the client portal session. If the server does not have the billing URL configured, a notice is shown indicating that the link is not configured yet.

(**Captura CLI-11**: internal **Billing and payments** screen of the client portal, viewed when the direct access redirects to the notice view; show the **Billing and payments** title, the explanatory text and the **Open billing portal** button; suggested caption: *«Billing access: the portal links to the external billing system without storing amounts or issuing its own invoices.»*)

---

## 7. Support

From the left sidebar menu, click **Support**:

- **If the server has the external support center address configured**, the **Support** menu item itself opens it directly in a **new tab**.
- **If no such external URL is configured**, the client portal's internal **Support** screen opens, combining different channels according to the server's active configuration:
  - **Support portal (SSO direct access):** card with the **Open Support** button, which starts single sign-on to FreeScout with your active organization, without entering a password again. Shown when FreeScout SSO is enabled.
  - **My support tickets and New support ticket:** when the FreeScout integration is enabled, you see the **My support tickets** list on the left (with number, status and subject). Clicking a ticket expands its messages and the **Reply** form (**Send answer** button). On the right is the **New support ticket** form, with the **Subject** and **Message** fields and the **Create ticket** button (sent with your authenticated account).
  - **Support center:** card with the **Support center** link/button, which opens the help desk in a new tab without forwarding the session (if unavailable, it shows the notice to use the contact form).
  - **Information and direct contact:** **How to request assistance**, **What can you ask about?** and **Request follow-up** blocks, plus the link cards **Contact form** (opens the public form on the Origen Salud site) and **Technical documentation**.

> **Warning you must always follow:** "Do not include passwords, API keys or other confidential data in support messages."

(**Captura CLI-12**: internal **Support** screen of the client portal, with the tickets section enabled; show the **Support** title, the **My support tickets** list (or its empty state) and the **New support ticket** form with **Subject**, **Message** and the **Create ticket** button; suggested caption: *«Client portal Support screen with ticket lookup and creation when the integration is enabled.»*; use fictitious subjects and no keys or passwords)

---

## 8. Common issues

| Issue | Likely cause | Action from the interface |
|---|---|---|
| The invitation link says it is invalid or expired | The link expired, was already used or was copied incorrectly | Ask an owner (`organization_owner`) or organization administrator (`organization_admin`) to send you a new invitation from **Users and permissions** |
| I accepted the invitation but did not enter the portal | This is expected behavior: accepting does not sign you in automatically | On the **Sign in to the client portal** screen, enter **Email** and **Password** and click **Sign in** |
| I do not see the **Invite member** form | My role does not have `member.invite` (for example I am `technical_admin`, `developer` or `viewer`, or I signed in without active membership) | Ask the owner or an organization administrator; check in **My organization** which organization is active |
| I do not see **API credentials** in the sidebar menu | My role does not have `credential.read` (`organization_owner`, `organization_admin` and `viewer` do not have it by default) | Ask the person with the **Technical administrator** role to manage the key, or have an administrator evaluate the appropriate role |
| I open **API credentials** but there is no **Create credential** or **Rotate** button | I have `credential.read` (for example the **Developer** role) but no creation/rotation permissions | Ask a member with the **Technical administrator** role to create or rotate the credential |
| I lost the newly created API key | The interface does not show the secret again | Ask a user with `credential.rotate` permission (**Technical administrator** role) to click **Rotate** and save the new key in a secure manager |
| The request still says "Additional information required" after I answered | The answer is recorded, but Operations must review it and change the status | Check the detail's history to confirm your answer is listed and wait for Operations' review |
| When I click **Billing and payments** it asks for a password or shows a notice | The organization is not linked yet or the company in Invoice Ninja requires its own credentials | Sign in with the billing portal credentials if you have them, or contact Billing/Support |
| When I click **Support** another tab opens | The server has the external support center URL configured | This is expected behavior: continue managing your request in that tab |

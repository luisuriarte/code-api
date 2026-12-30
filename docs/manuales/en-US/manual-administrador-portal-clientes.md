# Administrator manual — Client portal

**Date:** 2026-12-28  
**Audience:** active superadmin in the client portal (`os_customer.operator` record) and authorized staff for provisioning client organizations.  
**Entry site:** from the homepage of `https://med.origen.ar`, top-right **Client Portal** button → **Sign in to the client portal** screen → sign in with a superadmin account (**Email**, **Password**, **Sign in** button).  
**Evidence:** client portal operator screens for services, members and authentication, and the authorized customer organization provisioning script.

> **How to use this manual:** each screenshot is indicated **in parentheses** in the corresponding step (**Captura PADM-NN**): screen, what should be visible and suggested caption. Use a test environment or fictitious data; cover real CUITs, emails and external references. Capture before and after each activation or status change.

## Key principle

**There is no organization self-registration or automatic entitlement activation by invoice or webhook.** Creating the organization in the client portal, verifying the commercial condition (confirmed payment) and activating the technical entitlement are **three separate manual acts**, recorded with an actor and audited.

---

## 1. Creating a client organization in the client portal

**There is no screen to create a client organization.** From the homepage of `https://med.origen.ar`, the top-right **Management** button opens the internal system's **Admin sign in** screen (**Sign in** button), and its **Organizations** option creates editorial **collaborator** organizations: it does **not** create client portal organizations, and there is no synchronization between the two spaces. Within the client portal, the **My organization** option only switches the active organization and updates its visible details.

Creating a client organization is an **authorized manual provisioning** in the isolated `origen_codes_portal_clientes` database (schema `os_customer`), using the authorized provisioning script (test first in `origen_codes_portal_clientes_test` with fictitious data; do not run SQL in production without authorization):

1. Generate an opaque token (64 hex) with `bin2hex(random_bytes(32))` and compute its SHA-256 hash. **The clear-text token is never stored or logged**: it is sent only by email to the owner.
2. Run the script with `psql -v` passing the code, legal name, display name and owner's email, along with the token hash and its expiration. It creates the active organization and its invitation with the `organization_owner` role inside a transaction with a database-name guard.
3. Send the client portal invitation link (`https://med.origen.ar`) to the owner through the authorized channel, without exposing the token in the screenshot.
4. The owner opens that link: the client portal's **Accept invitation** screen opens, with the text "You were invited to join %organization%." and the **Invited email**. They fill in **Full name** and **New password** (minimum 12 characters) and click **Accept invitation**. The system creates their user and membership with the `organization_owner` role, marks the invitation as accepted and records the audit entry. **It does not sign them in automatically:** it redirects to the sign-in screen with the notice "Invitation accepted. Sign in with your password."
5. Only then, from the homepage of `https://med.origen.ar`, click the top-right **Client Portal** button; on the **Sign in to the client portal** screen, fill in **Email** and **Password** and click **Sign in**. Once inside, click **Users and permissions** in the sidebar and invite the rest of the team from **Invite member**.

(**Captura PADM-01**: client portal **Accept invitation** screen opened from the email link; show the inviting organization in the welcome text, the invited email (fictitious or covered), the **Full name** and **New password** fields without revealing a password, and the **Accept invitation** button; suggested caption: *«Authorized onboarding of the client organization's first owner by invitation: they set their password and then sign in manually to the portal.»*; hide the token, CUIT and real email)

### 1.1 Difference from the "Management" panel (collaborators)
- In `https://med.origen.ar`, **Management** button → **Admin sign in** screen (**Sign in** button) → **Organizations** and **Invitations** manage **organizations and collaborators** for catalogs/UVR, with catalog-specific roles and permissions; see `manual-colaboradores-codigos-descripciones-uvr-admin.md`.
- In **Client Portal → Users and permissions** you manage **users of a client organization**: invite, change roles and revoke. The roles assignable from that screen are `organization_admin`, `technical_admin`, `developer` and `viewer`; `organization_owner` is assigned only during initial provisioning.

---

## 2. Contract registration and verification of the commercial condition

From the homepage of `https://med.origen.ar`, click the top-right **Client Portal** button, sign in on **Sign in to the client portal** with **Email**, **Password** and the **Sign in** button (superadmin account), and click **My services** in the sidebar (the "Services and entitlements" screen). Scrolling to the bottom reveals the **Origen Salud operator panel** block. All writes require being an active portal superadmin and are audited.

### 2.1 Register contract
In the **Origen Salud operator panel** block, **Register verified contract** form:
- Select the **Organization**, enter the **External client reference** (the client's identifier in Invoice Ninja) and the **External item reference**.
- Press **Create contract**. It remains in a pending state with a verified-payment condition to be checked; **it does not store amounts**.
- Payment verification and subsequent activation check the contract's validity.

(**Captura PADM-02**: client portal → **My services** → **Origen Salud operator panel** block, "Register verified contract" card; show the Organization selector, External client reference, External item reference and the "Create contract" button; suggested caption: *«Contract registration with opaque external references; our own system stores no prices or amounts.»*)

### 2.2 Verify payment / commercial condition
On the same screen, **Verify confirmed payment** card:
1. Confirm **in Invoice Ninja** (`https://gestion.origen.ar`) that the quote or invoice has been paid and that the organization is up to date (see `manual-cobranza-invoice-ninja.md`).
2. Enter the **Contract ID** and press **Record verification**. Only a pending, unverified contract can be verified: it changes to active status with the "confirmed payment" condition, and records who verified it and when. The success message is "Confirmed payment verified. A manual activation decision is still required."
3. If the contract was already verified or is not pending, the operation fails and is audited without duplicating the mark.

(**Captura PADM-03**: **Verify confirmed payment** card of the **Origen Salud operator panel** block after pressing **Record verification**; show the **Contract ID** field, the **Record verification** button and the success message "Confirmed payment verified. A manual activation decision is still required."; suggested caption: *«Manual verification of the commercial condition with external evidence; who verified it and when is recorded, without amounts.»*)

---

## 3. Technical entitlement and activation

### 3.1 Create pending entitlement
In **My services** → **Origen Salud operator panel**, **Create pending entitlement** form:
- Select **Organization**, the service in the **Service** drop-down, the **Contract ID** (required) and, if applicable, the **Request ID (optional)**, and press **Create entitlement**.
- Validates that the organization is active, the service is available and the contract belongs to that organization. Creates the entitlement in **Pending activation** status and it appears in the **Pending entitlements** table (message "Entitlement created as pending.").

### 3.2 Activate
In the **Pending entitlements** table, press **Activate**:
- Requires superadmin status, the entitlement to be pending, and the contract to have verified, currently valid payment.
- If payment verification is missing, the system blocks with the exact notice `Cannot activate: confirmed payment has not been verified.` and records it in the audit trail.
- If there is already an active entitlement for the same organization and service, activation fails. On successful activation, "Service activated." appears and the entitlement changes to **Active** status, listed in **Registered entitlements** (where **Suspend** or **Revoke** is used, explained in §3.3).

(**Captura PADM-04**: **Pending entitlements** table of the **Origen Salud operator panel** block in **My services**; show the row with identifier, organization, service, contract, **Pending activation** status and the **Activate** button; suggested caption: *«Manual technical activation after verified payment: press Activate in Pending entitlements; the commercial condition and the technical decision are separate acts.»*)

### 3.3 Suspension, revocation and expiration
From **Registered entitlements** in the same block:
- **Suspend**: allows suspending an active entitlement according to the permitted transitions.
- **Revoke**: leaves it in revoked status (final state).
- **Expiration**: exists in the service and the database, but **has no button** on this screen; it is applied administratively with a reason.

**Expirations:**
- The contract validates its validity dates when verifying payment, activating and resolving access.
- The entitlement has an expiration date shown in the listing and validated when resolving access.

> **No automation:** there is no scheduled task or automatic notice of contract, entitlement or quota expiration, nor payment synchronization from Invoice Ninja. "Up to date" is checked in Invoice Ninja; technical access is checked in the client portal. Demo key expiration is validated on every call to the API.

---

## 4. Follow-up verification and common issues

| Symptom | Likely cause | Action |
|---|---|---|
| "Origen Salud operator panel" does not appear | The user is not an active superadmin of the client portal | Verify that the account has superadmin access; the panel is neither shown nor accepts actions from another user |
| `Cannot activate: confirmed payment has not been verified.` | Contract without payment verification or outside its validity period | Confirm payment in Invoice Ninja and press **Record verification** in the **Verify confirmed payment** card with the **Contract ID** before **Activate** |
| "Could not verify the payment" | Contract already verified or not pending | Do not retry; review the active contract in the table |
| The customer cannot see their access | Entitlement pending, suspended, revoked or expired | Review status and validity in **My services**; activate or renew the contract as appropriate |
| The organization does not appear in **My organization** | Missing provisioning in the client portal or the owner has not accepted the invitation yet | Provision using the authorized provisioning script and have the owner accept the link received by email |

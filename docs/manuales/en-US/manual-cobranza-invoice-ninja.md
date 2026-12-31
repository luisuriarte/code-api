# Billing manual - Invoice Ninja and evidence recording

**Date:** 2026-12-28  
**Audience:** billing/commercial team that operates Invoice Ninja and records the commercial status in the internal system.  
**Invoice Ninja domain:** `https://gestion.origen.ar` (operational domain provided by the team). Before uploading screenshots or enabling real HTTP calls, confirm with the responsible person that the environment configuration actually points to that domain.  
**Evidence:** `README-ENV.md`, `portal-clientes/Controllers/BillingController.php`, `portal-clientes/Services/EntitlementService.php`, `portal-clientes/Repositories/ContractRepository.php`, `src/Commercial/InvoiceNinjaClientProvisioner.php`, `docs/portal-clientes/informe-flujo-post-aceptacion-y-operacion-cliente.md`.

> **How to use this manual:** each screenshot is indicated **in parentheses** in the corresponding step (**Captura COB-NN**): screen, what should be visible, and suggested caption. The screenshots are from the **external Invoice Ninja system**, except those that indicate the Client portal. Use fictitious data or cover real company names, tax IDs, amounts, and magic links.

## 1. Source of truth and integration limits

- **Invoice Ninja is the commercial source of truth:** clients, quotes, invoices, payments, balance, and due dates live there.
- **The internal system does not store amounts, quotes, invoices, or payments:** it only stores opaque external references, manual verification status, and technical enablements.
- **There is no automatic payment synchronization or webhooks.** "Up to date" is checked in Invoice Ninja; then a superadmin records the verification in the Client portal.
- Automatic client creation in Invoice Ninja is **off by default**: approving a request in the **Operations** area of the `https://med.origen.ar` site **does not** create an external client while that option is off, and it **does not** roll back the local approval.

---

## 2. Client in Invoice Ninja

1. First identify the client organization. From `https://med.origen.ar`, click the **Management** button at the top right: the **Admin sign in** screen opens, where you enter **Email** and **Password** and click **Sign in** (session with `commercial.link.read` or `commercial.link.manage`). In the side menu click **Operations**, then **Commercial** (the **Commercial identity and links** screen opens), and in the **Technical organizations** table click the **Details** link in the row. **Do not** go to **Organizations** in the general menu: those are editorial collaborator organizations, not Client portal organizations.
2. In `https://gestion.origen.ar` (Invoice Ninja), search for the client by tax ID, company name, or contact.
3. If it exists and is unique, note the client's opaque identifier to link it from the organization's commercial record (in **Operations → Commercial → Details**), using the **Link manually** card (requires `commercial.link.manage`). If there is ambiguity, do not create a duplicate: resolve it in **Pending matches** (see `manual-operador-operaciones.md`).
4. If it does not exist, create it in Invoice Ninja (or explicitly enable writing to Invoice Ninja after approving the commercial request).

(**Captura COB-01**: client record in `https://gestion.origen.ar`; show company name, tax ID, contact, status, and client portal; suggested caption: *«Invoice Ninja: commercial source of truth. The link with the internal system uses only the client's opaque identifier.»*; cover real tax ID and contact)

---

## 3. Quote

1. In `https://gestion.origen.ar`, create or issue the quote with the items agreed in the approved commercial request.
2. When creating the contract in the Client portal (**Client Portal** → **Sign in** as superadmin → **My services** → **Origen Salud operator panel** → "Register verified contract"), enter only the **External client reference** and the **External item reference**; **do not** copy the amount.
3. Confirm quote acceptance in Invoice Ninja before issuing the invoice. The Client portal **does not automatically generate quotes**.

(**Captura COB-02**: quote in Invoice Ninja with accepted status; show number or reference, client, items, and status; suggested caption: *«Commercial quote accepted in Invoice Ninja; the internal system keeps only external references, with no amounts.»*)

---

## 4. Invoice and payment

1. Issue the invoice from the accepted quote in `https://gestion.origen.ar`.
2. Record the payment (full or partial, depending on the agreed terms) in Invoice Ninja and verify that the invoice is marked as paid.
3. Check the "up to date" status, balance, and due dates **in Invoice Ninja**: no payment automatically updates the internal system.

(**Captura COB-03**: paid invoice for a client in Invoice Ninja (`https://gestion.origen.ar`); show the invoice number, client, paid status, and recorded payment date; suggested caption: *«Payment and due dates are checked in Invoice Ninja; they are not synchronized or stored in the internal system.»*; cover real tax IDs, emails, and amounts)

---

## 5. Record evidence in the internal system

After confirming payment in Invoice Ninja, an **active superadmin** signs in from `https://med.origen.ar` by clicking the **Client Portal** button at the top right; on the **Sign in to the client portal** screen they fill in **Email** and **Password** and click **Sign in**. Then they click **My services** in the side menu and scroll down to the **Origen Salud operator panel** block (see `manual-administrador-portal-clientes.md`):

1. **Verify confirmed payment:** enter the contract ID and click **Record verification**. It marks the contract as active and payment-confirmed, stores who verified it and when, and audits the action.
2. **Enable service:** in the **Pending entitlements** table click **Activate**. It only works if the contract is verified and current; otherwise the system warns that the confirmed payment has not been verified yet.
3. **Suspend or revoke:** from **Registered entitlements**, as appropriate. Since there is no automatic expiration notice, validity control is manual.

> **Recommended evidence for audit:** Invoice Ninja invoice or receipt number and payment date in the internal commercial note; the internal system's contract and enablement **do not** store amounts.

(**Captura COB-04**: result of **Record verification** in the **Origen Salud operator panel** block of **My services** in the Client portal; show the success message "Confirmed payment verified. A manual activation decision is still required." and the **Verify confirmed payment** card; suggested caption: *«Manual verification of the confirmed payment is recorded in the operator panel before enabling the service.»*; cover real identifiers)

### 5.1 Link to the client's billing portal
- In the Client portal, the **Billing and payments** option shows the **Open billing portal** button: if the organization is linked and Invoice Ninja returns a valid contact identifier, it generates a direct link; if it is not linked or the company requires a password, it opens the configured general URL and shows the corresponding notice.

---

## 6. Billing close checklist

- [ ] Unique client identified in `https://gestion.origen.ar` (no duplicates or pending ambiguous matches).
- [ ] Quote accepted and invoice issued/paid in Invoice Ninja.
- [ ] External client and item references recorded in the internal system contract, with no amounts.
- [ ] Manual payment verification performed by a superadmin in **My services**.
- [ ] Enablement active and validity periods verified.
- [ ] If a request was approved with Invoice Ninja writing off, the external creation or link was coordinated manually.
- [ ] Screenshots without real tax IDs, amounts, emails, or magic links.

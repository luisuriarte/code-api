# API demo manual — one-time request, access email, and limits

**Date:** 2026-12-28  
**Audience:** external demo requesters and operators validating the flow.  
**Entry site:** `https://med.origen.ar` → in the main navigation bar, **Services** item (opens the Service Request form; visible only when the public request link is enabled).  
**Evidence:** `portal/Controllers/ServiceRequestController.php`, `portal/Services/ServiceRequestService.php`, `portal/Services/TrialApiProvisioner.php`, `api/http/ApiKeyAuthenticator.php`, `api/index.php`, `portal/Views/service-request.php`, `portal/Views/partials/nav-links.php`, `portal/translations/messages.es-AR.yaml`, `portal/SmtpMailer.php`, `README-ENV.md`.

> **How to use this manual:** each screenshot is indicated **in parentheses** in the corresponding step (**Captura DEMO-NN**): screen/email/response, what should be visible, and suggested caption. **Never** capture the real demo key: replace it with `org_demo_XXXX...` and cover the requester's email.

## 1. What a demo request does (and does not do)

From the home page at `https://med.origen.ar`, click **Services** in the top bar and add the **`API-DEMO-10D`** product (10 days) from the **Service Request** form:

1. It issues an `org_demo_...` key **immediately**, which is stored in the API database with its expiration and limits (`rate_limit_per_second`, `daily_limit`, `expires_at`, `is_active`).
2. It records the request with an `SR-...` reference in the public request log.
3. It sends **only one API Demo access email** in Spanish, with the key, the reference, the UTC expiration, and the limits.
4. It **does not** send the internal notice or the generic "human review" confirmation. The success screen says **"Demo API access activated"**.
5. If WhatsApp notifications are active, the operator receives the notice with the `[DEMO 10D EMITIDA]` suffix.
6. **Only one demo per email address.** A retry with the same email is rejected without issuing a key or recording a new request.

Enablement requirements: `API_TRIAL_ENABLED=true` and `API_TRIAL_PRODUCT_KEY=API-DEMO-10D` (default value).

---

## 2. Step by step for the requester

### 2.1 Reach the form and complete it
1. Open the browser at the home page of `https://med.origen.ar`.
2. In the top navigation bar, click **Services** (or the access request button/link shown on the home page): the **Service Request** page opens.
3. In the **Available services** block, find the card whose title is **`API-DEMO-10D`**, leave **Quantity** as `1`, and click the **Add** button on that card. The product is added to **Your selected services**.
4. In the **Your organization details** block, complete **Organization** *, **Full name** *, **Work email** *, **Country** (optional), **Tax ID (optional)**, and **Comments** (optional), and check the box "I agree that Origen Salud may contact me to assess this request.".
5. Click the **Send request** button.

(**Captura DEMO-01**: **Service Request** form opened from `https://med.origen.ar` by clicking **Services**, with the `API-DEMO-10D` card and its **Add** button next to the **Your selected services** block; suggested caption: *«Public API demo request: 10 days, one key per email address, no account and no human review.»*; hide real data)

### 2.2 On-screen confirmation
After clicking **Send request**, the same page shows the notice **"Demo API access activated"**, the text "We sent you a single email with your 10-day trial access key..." and the `SR-...` reference number. The key is **not** shown on screen: it arrives by email.

(**Captura DEMO-02**: on-screen confirmation message after submitting the demo; show "Demo API access activated", the single-email text, and the reference; suggested caption: *«The demo issues the key immediately and tells the user on screen that the key arrives by email.»*)

### 2.3 Single access email
The indicated inbox receives a message with subject `Origen Salud - Acceso API Demo (10 días) [SR-...]` containing:
- Reference `SR-...`.
- `API Key Demo: org_demo_...`.
- UTC expiration.
- Example URL: `https://api.origen.ar/v1/search?q=diabetes&limit=10`.
- Header to use it: `X-API-Key: org_demo_...`.
- Limits: 10-day validity, 1 request/second, 100 requests/day, maximum 10 results per request, and maximum offset 20.

(**Captura DEMO-03**: email received in the email client; show subject, reference, masked key `org_demo_XXXX...`, UTC expiration, and limits block; suggested caption: *«Only the demo access email is sent, in Spanish, with the key, expiration, and limits.»*; hide real key and email)

### 2.4 Rejection for an already used email
If the form is submitted again with the same email address (which already has a registered demo), the screen shows **"We could not send the request"** and **"A trial key is already registered for this email address."**

No new key and no new request are created. For commercial access, the interested person must contact Origen Salud (do not resubmit the form with the same email).

(**Captura DEMO-04**: error message on the form after resubmitting with an email that already had a demo; show "We could not send the request" and the notice that a trial key is already registered; suggested caption: *«One demo per email: the second attempt creates no new key and no new request.»*)

---

## 3. Using the key and expected errors

Calls are made directly to the API (`https://api.origen.ar`), not from the website: the key is sent in the `X-API-Key` header.

```bash
curl -H "X-API-Key: org_demo_XXXX..." "https://api.origen.ar/v1/search?q=diabetes&limit=10"
```

| Situation | HTTP response | Error code |
|---|---|---|
| Valid key within limits | `200` | — |
| Expired or inactive key | `403` | `trial_expired` |
| More than 1 request/second | `429` | `rate_limit_exceeded` |
| More than 100 requests in 24 h | `429` | `rate_limit_exceeded` (trial mark) |
| `limit` or `count` greater than 10 | `403` | `trial_limit_exceeded` |
| `offset` greater than 20 | `403` | `trial_pagination_limit` |
| Nonexistent or revoked key | `401` | generic message (does not reveal existence) |

If `limit` or `count` are not sent, the trial API sets them to 10 automatically. The key is validated on each request against the demo registry.

(**Captura DEMO-05**: a single `curl` or Postman run against `https://api.origen.ar/v1/search?q=diabetes&limit=10` with the `X-API-Key` header masked and the `200` response with results; suggested caption: *«Valid request with a current demo key: expiration, rate, result, and pagination errors are explained in the table above.»*; always hide the real key)

---

## 4. Operator verification (read-only)

- Confirm in the requester's inbox that **only one** message arrived: the API Demo access message (no internal notice and no generic confirmation).
- The internal WhatsApp notice, if enabled, includes `[DEMO 10D EMITIDA]`.
- The public request and the demo key remain in the database; **query only with `SELECT` and never execute SQL in production**. Deactivating a demo or reissuing it for the same email requires explicit instruction from the database owner.

## 5. Common issues

| Symptom | Likely cause | Action |
|---|---|---|
| "A trial key is already registered for this email address." | The email already issued a demo | Use the original email or request commercial access; do not resubmit with the same email |
| `403 trial_expired` | 10 days passed since issuance or the key was deactivated | Request commercial access (the demo is not reissued for the same email) |
| `429 rate_limit_exceeded` | Exceeded 1 request/second or 100 requests/day | Wait 1 second or for the daily window to renew |
| `403 trial_limit_exceeded` / `trial_pagination_limit` | Result limit greater than 10 or offset greater than 20 | Adjust parameters to demo limits |
| The email did not arrive | Outbound mail failure or spam filter | Check the server error log by reference; the demo record already exists, so it **cannot** be reissued by resubmitting the form |

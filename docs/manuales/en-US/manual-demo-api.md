# API demo manual — single request, access email and limits

**Date:** 2026-12-28  
**Audience:** external demo requesters and operators who validate the flow.  
**Entry site:** `https://med.origen.ar` → **Services** item in the main navigation bar (opens the Service Request form; visible only if the public request link is enabled).  
**Evidence:** public Service Request form, demo access email and the API's demo key registration.

> **How to use this manual:** each screenshot is indicated **in parentheses** in the corresponding step (**Captura DEMO-NN**): screen/email/response, what should be visible and suggested caption. **Never** capture the real demo key: replace it with `org_demo_XXXX...` and cover the requester's email.

## 1. What a demo request does (and does not do)

From the homepage of `https://med.origen.ar`, click **Services** in the top bar and add the product `API-DEMO-10D` (10 days) from the **Service Request** form:

1. An `org_demo_...` key is issued **immediately** and registered in the API database with its expiration and limits (`rate_limit_per_second`, `daily_limit`, `expires_at`, `is_active`).
2. The request is recorded with an `SR-...` reference in the public requests log.
3. **Only one Demo API access email** is sent, in Spanish, with the key, the reference, the UTC expiration and the limits.
4. **Neither** the internal notice **nor** the generic "human review" confirmation is sent. The success screen says **"Demo API access activated"**.
5. If WhatsApp notifications are active, the operator receives the notice with the suffix `[DEMO 10D EMITIDA]`.
6. **One demo per email address.** A retry with the same email is rejected without issuing a key or registering a new request.

Enablement requirements: `API_TRIAL_ENABLED=true` and `API_TRIAL_PRODUCT_KEY=API-DEMO-10D` (default value).

---

## 2. Step by step for the requester

### 2.1 Reach and complete the form
1. Open your browser to the homepage of `https://med.origen.ar`.
2. In the top navigation bar, click **Services** (or the access request button/link shown on the homepage): the **Service Request** page opens.
3. In the **Available services** block, find the card titled `API-DEMO-10D`, leave **Quantity** at `1` and click the **Add** button on that card. The product is added to **Your selected services**.
4. In the **Your organization details** block, fill in **Organization** *, **Full name** *, **Work email** *, **Country** (optional), **Tax ID (optional)** and **Comments** (optional), and check the box "I agree that Origen Salud may contact me to assess this request.".
5. Press **Send request**.

(**Captura DEMO-01**: **Service Request** form opened from `https://med.origen.ar` by clicking **Services**, with the `API-DEMO-10D` card and its **Add** button next to the **Your selected services** block; suggested caption: *«Public Demo API request: 10 days, one key per email address, no account or human review.»*; hide real data)

### 2.2 On-screen confirmation
After pressing **Send request**, the same page shows the notice **"Demo API access activated"**, the text "We sent you a single email with your 10-day trial key and the Demo limits." and the reference number `SR-...`. The key is **not** shown on screen: it arrives by email.

(**Captura DEMO-02**: on-screen confirmation message after submitting the demo; show "Demo API access activated", the single-email text and the reference; suggested caption: *«The demo issues the key immediately and informs on screen that the key arrives by email.»*)

### 2.3 Single access email
The mailbox provided receives a message with the subject `Origen Salud - Demo API access (10 days) [SR-...]` containing:
- Reference `SR-...`.
- `API Key Demo: org_demo_...`.
- Expiration in UTC.
- Example URL: `https://api.origen.ar/v1/search?q=diabetes&limit=10`.
- Header to use it: `X-API-Key: org_demo_...`.
- Limits: 10-day validity, 1 request/second, 100 requests/day, maximum 10 results per query and maximum offset 20.

(**Captura DEMO-03**: email received in the email client; show the subject, reference, masked key `org_demo_XXXX...`, UTC expiration and limits block; suggested caption: *«Only the demo access email is sent, in Spanish, with the key, expiration and limits.»*; hide the real key and email)

### 2.4 Rejection for an already used email
If the form is submitted again with the same email address (which already has a demo registered), the screen shows **"We could not send the request"** and **"A trial API key has already been requested for this email address."**

No new key or new request is generated. For commercial access, the interested party must contact Origen Salud (do not resubmit the form with the same email).

(**Captura DEMO-04**: error message on the form after resubmitting with an email that already had a demo; show "We could not send the request" and the notice that a trial key is already registered; suggested caption: *«One demo per email: the second attempt creates no key or new request.»*)

---

## 3. Key usage and expected errors

Calls are made directly to the API (`https://api.origen.ar`), not from the website: send the key in the `X-API-Key` header.

```bash
curl -H "X-API-Key: org_demo_XXXX..." "https://api.origen.ar/v1/search?q=diabetes&limit=10"
```

| Situation | HTTP response | Error code |
|---|---|---|
| Valid key within limits | `200` | — |
| Expired or inactive key | `403` | `trial_expired` |
| More than 1 request/second | `429` | `rate_limit_exceeded` |
| More than 100 requests in 24 h | `429` | `rate_limit_exceeded` (trial marker) |
| `limit` or `count` greater than 10 | `403` | `trial_limit_exceeded` |
| `offset` greater than 20 | `403` | `trial_pagination_limit` |
| Non-existent or revoked key | `401` | generic message (does not disclose existence) |

If `limit` or `count` is not sent, the trial API automatically sets them to 10. The key is validated on every request against the demo registry.

(**Captura DEMO-05**: a single `curl` or Postman run against `https://api.origen.ar/v1/search?q=diabetes&limit=10` with the masked `X-API-Key` header and the `200` response with results; suggested caption: *«Valid query with an active demo key: expiration, rate, result and pagination errors are explained in the table above.»*; always hide the real key)

---

## 4. Operator verification (read-only)

- Confirm in the requester's mailbox that **only one** message arrived: the Demo API access email (no internal notice or generic confirmation).
- The internal WhatsApp notice, if enabled, includes `[DEMO 10D EMITIDA]`.
- The public request and the demo key remain in the database; **query with `SELECT` only and do not run SQL in production**. Disabling a demo or reissuing for the same email requires explicit instruction from the database owner.

## 5. Common issues

| Symptom | Likely cause | Action |
|---|---|---|
| "A trial API key has already been requested for this email" | The email already issued a demo | Use the original email or request commercial access; do not resubmit with the same email |
| `403 trial_expired` | 10 days have passed since issuance or the key was deactivated | Request commercial access (the demo is not reissued to the same email) |
| `429 rate_limit_exceeded` | Exceeded 1 request/second or 100 requests/day | Wait 1 second or for the daily window to reset |
| `403 trial_limit_exceeded` / `trial_pagination_limit` | Result limit greater than 10 or offset greater than 20 | Adjust parameters to the demo caps |
| The email did not arrive | Outgoing mail failure or spam filter | Check the server error log by the reference; the demo record already exists, so it **cannot** be reissued by resubmitting the form |

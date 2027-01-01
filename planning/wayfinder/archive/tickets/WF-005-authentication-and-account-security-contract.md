# Authentication and Account Security Contract

**Labels:** `wayfinder:grilling`
**Mode:** HITL
**Status:** Closed
**Gate:** Completed Agent OS authentication contract
**Map:** [Slim AccessControl Application](../slim-access-control-application-map.md)
**Depends on:** WF-003, WF-004

## Question

What production-grade browser authentication and account-security contract should Slim place around Fight
AccessControl's application capabilities?

## Must decide

- Define access-token issuance and verification, claims, key-ring and rotation behavior, and clock policy.
- Define rotating refresh-session cookies, reuse detection, family revocation, expiry, device/session visibility, and
  server-side authoritative checks.
- Define SPA startup restoration, token storage boundaries, refresh serialization, expiry races, and failure recovery.
- Settle cookie attributes, CSRF defense, allowed-origin policy, CORS behavior, and request credential rules.
- Settle throttling dimensions and responses for authentication, recovery, invitation, and credential-sensitive paths.
- Map invitation, activation, password and credential lifecycle, recovery, lock or disable behavior, logout, logout-all,
  and administrator revocation.
- Identify audit events and privacy-safe error behavior for every security-sensitive transition.
- Keep short-lived access tokens only in client memory and refresh credentials only in Secure, HttpOnly cookies;
  rotate refresh credentials, detect reuse, reject expired/revoked/replayed/concurrent losers, and protect every
  cookie-backed operation with CSRF/Origin defenses.
- Rate-limit authentication and recovery by appropriate account/source dimensions, keep responses enumeration-safe,
  and prohibit credentials, bearer tokens, secrets, or raw sensitive request material in logs.

## Resolution boundary

This ticket settles the security model and browser session lifecycle. It does not implement cryptography, choose
undocumented package internals, finalize operation paths, or authorize public self-registration. Unresolved claims,
lifetimes, cookie details, rate limits, and credential parameters remain in scope.

## Resolution

The maintainer approved this contract. The 2026-10-24 direction selects the completed Agent OS authentication/frontend flow as the
reference, superseding the earlier Symfony prerequisite. The reference gate is met: Agent OS closed its
[authentication design](https://github.com/johnnickell/fight-agent-os/blob/4261cb47116863ac868ac602093730c2bd33f757/planning/wayfinder/tickets/WF-005-design-authentication-and-authorization-journeys.md),
and its [authentication, session and CSRF work](https://github.com/johnnickell/fight-agent-os/blob/4261cb47116863ac868ac602093730c2bd33f757/planning/tasks/00579-TASK.md#independent-acceptance-and-integrated-verification)
passed independent Review and QA, with a full build at reference revision `4261cb47116863ac868ac602093730c2bd33f757`.
That qualifies the reference, not Slim's integration or production readiness.

### Approved baseline: preserve the shipped contract

The maintainer approved keeping Slim's documented account behavior where it already meets the agreed security requirements.
Use the Agent OS reference and applicable tests to fill specific gaps, not to replace accepted Slim flows or copy its
application code. [Slim's account guide](../../../../docs/engineering/LOCAL_ACCOUNT.md#browser-api-v1) already documents
invite-only activation and sign-in, memory-only access tokens, rotating refresh cookies, exact Origin and CSRF
checks, safe recovery, and selected-session revocation against live authority. Preserve those guarantees and the
existing browser/API contract. WF-006 owns the authority model and WF-008 owns operation paths.

### Approved default: shared-secret signing

The maintainer approved shared-secret signing (HS256) as Slim's default for access tokens, following the
[Agent OS reference](https://github.com/johnnickell/fight-agent-os/blob/4261cb47116863ac868ac602093730c2bd33f757/docs/engineering/ACCESS_TOKENS.md#external-configuration-before-boot).
This supersedes the earlier asymmetric-signing requirement. Revisit it if independent services need to verify
access tokens without also gaining the ability to sign them.

### Approved policy: signing-key rotation

The maintainer approved the Agent OS rotation policy for production, not as an MVP retrofit. For a scheduled rotation, issue
new access tokens with the new signing key. Accept unexpired tokens signed by the preceding key only until their
normal expiry, with a hard cutoff 15 minutes after the last old-key issuance and no extra grace, as in Agent OS.
Continue live session and authority checks. For suspected key compromise, stop trusting that key immediately;
do not apply the scheduled overlap. Leave key storage and deployment mechanics to the owning work. This approval
does not mean Slim supports overlapping keys today.

### Approved MVP scope: no sign-out-everywhere action

The maintainer deferred a dedicated self-service bulk sign-out action. Keep current-session logout and
selected-session revocation, and preserve all-session revocation on password change or reset. This does not
settle administrator revocation or change existing sessions and permissions.

### Approved MVP requirement: durable account-security audit

The maintainer requires durable audit in the MVP for invitation and activation, password change and recovery
completion, and explicit session revocation. Follow the [Agent OS PostgreSQL audit reference](https://github.com/johnnickell/fight-agent-os/blob/develop/tests/Integration/Postgres/AuditDeliveryPersistenceTest.php).
Required audit and the account change commit together under WF-004; either failure rolls back both. Record the
actor, action and affected subject without credentials, tokens or raw sensitive inputs. Routine authenticated reads
are out of scope; WF-006 owns authorization audit. [Slim's account guide](../../../../docs/engineering/LOCAL_ACCOUNT.md#locked-php-contracts)
does not claim durable audit for the shipped account stores. Carry this gap into the implementation handoff; this
decision does not start implementation or change the order of existing TASKs.

### Approved policy: account and source rate limits

Slim's [PostgreSQL admission adapter](../../../../src/Adapter/Persistence/Account/PostgresLoginThrottle.php) enforces
five login attempts per canonical email and 300 submissions per guarded operation per 15 minutes. It does not
provide a per-source bucket or a reset-request budget per email. The local TLS relay's address is not a trustworthy
client identity. [Agent OS's security policy](https://github.com/johnnickell/fight-agent-os/blob/4261cb47116863ac868ac602093730c2bd33f757/docs/engineering/SECURITY_ENVELOPE.md#tools-and-limits)
also bounds client-network attempts and limits reset requests to three per canonical email per 15 minutes.

The maintainer approved keeping Slim's existing limits. Add the Agent OS reset-request limit without changing the generic
public response or distinguishing known accounts from unknown ones. Require per-source limits before exposing
account routes beyond the local preview, using a qualified client identity at the trusted ingress. Do not key them
on the shared relay or an untrusted forwarding header. Apply invitation limits with the invitation operations that
need them, rather than creating a general limiter in advance.

### Approved browser and lifecycle rules

Keep the [documented Slim browser contract](../../../../docs/engineering/LOCAL_ACCOUNT.md#browser-api-v1): same-origin
only, no cross-origin credentialed access, exact Origin and CSRF checks on cookie-backed mutations, memory-only
access tokens, and rotating host-only refresh cookies. Keep the existing token and session lifetimes. Use the
shared frontend coordinator for session restoration and bounded refresh conflict recovery; do not add a second
coordinator, persist credentials in browser storage, or replay business writes after refresh. Confirm current
session and user authority on protected requests; a signed token alone is not sufficient.

For future administration, follow [Agent OS's tested lifecycle behavior](https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/INTEGRATED_SECURITY_EVIDENCE.md):
disabling an account retires all its sessions, re-enabling does not revive them, and an administrator revoking a
selected session affects only that session and denies further use immediately. This defines the session effects,
not the actor permissions or routes; WF-006 and WF-008 own those. Preserve package password and credential rules,
generic failures and redacted diagnostics. Carry forward the approved audit, reset-request limit, production
rotation and trusted client-source limits as gaps to implement, not as shipped claims.

This closes the planning decision without creating a replacement authentication flow or starting implementation.

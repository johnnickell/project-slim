# Starter HTTP contract

After the frontend build, `GET /` returns HTTP 200 and the Project Slim workspace as `text/html`. The browser
loads the built assets from `/build/assets/`. Before the bundle exists, `GET /` keeps the uncached plain-text
`Fight Slim starter is ready.` response so runtime probes can check that Slim is running. That response does not
confirm frontend readiness. There is no browser catch-all. The [first-admin preview](LOCAL_ACCOUNT.md#browser-api-v1)
owns its versioned account API, guarded browser mutations and no-store session responses. The behavior below
covers the retained starter routes and shared safe failures.

The global error boundary returns JSend JSON for failures surfaced by the request middleware, routing and handlers;
it does not wrap successful responses or set a general API success schema.

| Outcome | HTTP status | JSON body | Additional response headers |
| --- | --- | --- | --- |
| Malformed request JSON | 400 | `{"status":"fail","data":{"message":"Invalid input."}}` | — |
| Unknown route | 404 | `{"status":"fail","data":{"message":"Resource not found."}}` | — |
| Method not allowed | 405 | `{"status":"fail","data":{"message":"Method not allowed."}}` | `Allow` from Slim's allowed methods |
| Unexpected failure, including an unrecognized Slim HTTP exception | 500 | `{"status":"error","message":"Internal server error."}` | — |

These errors carry `Content-Type: application/json`. The application translates only the two native routing types above; it does not infer status or headers from exception text or numeric codes. Common's released safe error policy handles presentation, including any explicitly classified Common failures. The account profile separately declares its Bearer challenge and retry hints; these do not apply to the original starter routes. This starter does not send exception details to a diagnostic sink.

Common's released `JsonRequestMiddleware` parses POST, PUT, PATCH and DELETE requests with a `Content-Type` beginning with `application/json`. Decoded arrays and objects populate the parsed body; valid JSON scalars and `null` produce an empty parsed array. Outside `/api/v1`, parsing happens before routing, so a malformed matching body takes precedence over a routing error. Versioned account requests instead validate bounded JSON on matched mutation routes. Slim classifies a JSON exception from the parser as 400 only if the next handler has not yet started. A JSON exception from downstream is an unexpected 500.

### Request failure flow

The arrows show request order through the existing middleware, not class dependencies.

```text
1. Common: safe JSend renderer wraps the request pipeline
   -> 2. Slim adapter calls the Common JSON parser
         JSON exception before the next handler starts -> safe 400 via step 1
      -> 3. Slim translates the router's 404 and 405 (with Allow)
         -> 4. Slim router and route handler
               Downstream JSON exception -> safe 500 via step 1
```

[Middleware registration](../../config/middleware.php) defines the order. The [JSON adapter](../../src/Adapter/Http/JsonRequestBodyMiddleware.php) marks entry to the next handler; the [routing adapter](../../src/Adapter/Http/SlimHttpExceptionMiddleware.php) supplies the two routing translations. This is a source trace, not a deployment or a general framework-error matrix.

### Compatibility

This deliberately replaces the previous public parser detail/500 and exception-message envelopes. Routing 404 retains its status but changes from a top-level `error` message to a fixed `fail` body, and 405 now carries `Allow` instead of embedding a method list in the body. Unexpected 500 keeps its status but uses the fixed generic message. This bounded contract informs [WF-003](../../planning/wayfinder/tickets/WF-003-slim-adr-and-openapi-contract.md); it does not settle the future versioned API, negotiation, authentication or OpenAPI contract.

# Starter HTTP contract

`GET /` keeps its HTTP 200 response and exact body `Fight Slim starter is ready.`. The starter has no production API routes. The global error boundary returns JSend JSON for failures surfaced by the request middleware, routing and handlers; it does not wrap successful responses or set a general API success schema.

| Outcome | HTTP status | JSON body | Additional response headers |
| --- | --- | --- | --- |
| Malformed request JSON | 400 | `{"status":"fail","data":{"message":"Invalid input."}}` | — |
| Unknown route | 404 | `{"status":"fail","data":{"message":"Resource not found."}}` | — |
| Method not allowed | 405 | `{"status":"fail","data":{"message":"Method not allowed."}}` | `Allow` from Slim's allowed methods |
| Unexpected failure, including an unrecognized Slim HTTP exception | 500 | `{"status":"error","message":"Internal server error."}` | — |

These errors carry `Content-Type: application/json`. The application translates only the two native routing types above; it does not infer status or headers from exception text or numeric codes. Common's released safe error policy handles presentation, including any explicitly classified Common failures. No authentication challenge, application retry hints or additional business mappings are introduced. This starter does not send exception details to a diagnostic sink.

Request JSON parsing retains the starter's existing trigger: POST, PUT, PATCH and DELETE with a `Content-Type` beginning with `application/json`. Parsing happens before routing; a malformed matching body takes precedence over a routing error. As before, decoded arrays/objects populate the parsed body and valid JSON scalars or `null` become an empty parsed array. Only decoding errors at this request seam become 400. A JSON exception thrown later in a handler is an unexpected 500.

This deliberately replaces the previous public parser detail/500 and exception-message envelopes. Routing 404 retains its status but changes from a top-level `error` message to a fixed `fail` body, and 405 now carries `Allow` instead of embedding a method list in the body. Unexpected 500 keeps its status but uses the fixed generic message. This bounded contract informs [WF-003](../../planning/wayfinder/tickets/WF-003-slim-adr-and-openapi-contract.md); it does not settle the future versioned API, negotiation, authentication or OpenAPI contract.

# CitOmni HTTP

Deterministic HTTP bootstrapping, routing, requests, responses, templating, sessions, cookies, and web security for CitOmni applications.

`citomni/http` is CitOmni's HTTP delivery layer. It boots an application in HTTP mode, composes configuration, routes, and services through `citomni/kernel`, dispatches requests to explicit controllers, and provides the common HTTP-facing tools those controllers need.

The package separates **HTTP mechanics** from application logic. It owns how a request enters an app, which controller receives it, how a response is emitted, and the transport-specific safeguards around that process. It does not own an application's domain model, database queries, authentication identities, or business workflows.

Services are registered by stable IDs and resolved lazily through the CitOmni `App`. Routing is an explicit map, not a controller scan. Templates use CitOmni's own syntax and explicit layers, not an assumed Twig runtime.

---

## Highlights

- **PHP 8.5+** with Composer and `citomni/kernel`.
- **One HTTP lifecycle** through `\CitOmni\Http\Kernel::run()` with early error handling, POST-size protection, optional Fetch Metadata isolation, maintenance enforcement, and routing.
- **Deterministic configuration, service, and route maps** composed from vendor defaults, providers, application files, and environment overlays.
- **Explicit exact and placeholder routes** with method negotiation, automatic `HEAD`/`OPTIONS`, and consistent 404/405/500 handling.
- **App-aware request and response services** for input, JSON, headers, proxy-aware client information, redirects, API responses, and downloads.
- **CitOmni TemplateEngine** with layered references, escaped and raw output, layouts, partials, helper closures, and compiled caches.
- **Layered CSRF protection** using Fetch Metadata, Origin/Referer, and session tokens, with optional token masking.
- **Deliberate session lifecycle** where reads do not create a new session, writes start one, and sensitive ID rotation is explicit.
- **Shared cookie attribute policy** for application cookies and the session cookie, including host-only defaults and `SameSite` validation.
- **Flash messages, old input, and validation errors** for POST/Redirect/GET flows.
- **Optional image-backed captcha challenges** with one attempt per challenge, using `citomni/image` for code rendering.
- **HMAC-authenticated webhooks** with timestamp freshness, context binding, optional IP restrictions, and filesystem nonce replay protection.
- **Maintenance mode** backed by an atomic flag file, a client IP allowlist, and HTTP 503 responses.
- **Structured HTTP error logging** with rotation, request correlation, and safe error-page fallbacks.
- **HTTP diagnostics and operations endpoints** with access restrictions appropriate to their purpose.
- **Small supporting services** for localized dates and inline icons.

---

## What this package is

`citomni/http` is the transport adapter for browser and HTTP API applications built on CitOmni.

In a typical request it:

1. Starts a response buffer.
2. Builds the HTTP-mode `App` from configuration, provider registrations, and optional compiled maps.
3. Installs the HTTP error handler, runs PHP in UTC, and applies the app's locale and charset.
4. Resolves the application's public URL and configured trusted proxies.
5. Rejects POST requests whose declared body length exceeds PHP's `post_max_size`.
6. Enforces the optional global Fetch Metadata policy.
7. Enforces the maintenance flag.
8. Matches the request against the explicit route table and invokes its controller action.
9. Lets the action render a template or produce a response.

The kernel does not turn every application into a large HTTP framework. Controllers remain thin adapters, and shared business behavior belongs in Operations, Repositories, or other appropriate CitOmni layers.

---

## What this package provides

The vendor HTTP service map currently registers these IDs:

| Service ID | Class | Responsibility |
|---|---|---|
| `request` | `Service\Request` | HTTP input, headers, JSON, URL and client IP |
| `response` | `Service\Response` | Status, headers, redirects, JSON, HTML, text and downloads |
| `router` | `Service\Router` | Route matching and controller dispatch |
| `errorHandler` | `Service\ErrorHandler` | Errors, structured logs and fallback responses |
| `tplEngine` | `Service\TemplateEngine` | Layered template compilation and rendering |
| `session` | `Service\Session` | PHP session storage and identity lifecycle |
| `cookie` | `Service\Cookie` | Cookie writing, reading and attribute resolution |
| `flash` | `Service\Flash` | One-redirect messages, form input and errors |
| `csrf` | `Service\Csrf` | CSRF tokens and layered request verification |
| `captcha` | `Service\Captcha` | Session-backed captcha challenge lifecycle |
| `webhooksAuth` | `Service\WebhooksAuth` | Signed inbound webhook authentication |
| `nonce` | `Service\Nonce` | Single-use, filesystem-backed replay ledger |
| `maintenance` | `Service\Maintenance` | Maintenance flag management and HTTP guard |
| `datetime` | `Service\Datetime` | Localized date/time formatting |
| `icon` | `Service\Icon` | Layer-owned inline SVG icon lookup |

These are **15** vendor baseline service IDs. Applications and providers can override registrations through the service-map merge. A different registered implementation may therefore occupy an ID in a particular application.

The package also supplies `Kernel`, its vendor `Boot\Registry`, public and system controllers, the `Policy\FetchMetadataPolicy` decision class, pure `Util\PositiveInt`, `Util\RoutePath` and `Util\Url` helpers, installation scaffolds, templates, translations, and package-specific exceptions.

---

## What this package owns

- The HTTP kernel and request lifecycle.
- The vendor HTTP service, configuration, and route baselines.
- Request parsing and HTTP transport details.
- HTTP route dispatch and method policy.
- Response status, headers, bodies, and downloads.
- Trusted template loading, compilation, and rendering.
- HTTP-oriented CSRF, captcha, cookie, session, and webhook integration.
- Filesystem nonce claims and maintenance flags.
- HTTP error presentation and structured error logs.
- The supplied system routes and installation scaffolds.

---

## What this package does not own

- Application business operations and domain decisions.
- SQL, database schema, or persistence repositories.
- User authentication, accounts, roles, or MFA; those belong to `citomni/authenticate`.
- The underlying image-processing engine; captcha rendering delegates to `citomni/image`.
- The `txt`, database, mail, application log and `slugger` services from `citomni/infrastructure`.
- Automated CSRF validation on every controller action. A controller must explicitly invoke the CSRF service where needed.
- Webhook delivery by a remote sender. The package verifies inbound requests; the sending system must implement the signing protocol.
- An external template language such as Twig.
- Generic remote file storage, object storage, antivirus scanning, or a database-backed media library.

Application-specific validation and authorization remain the responsibility of the caller, even when the HTTP layer provides useful primitives.

---

## Relationship to other CitOmni packages

```text
citomni/kernel
      ↑
citomni/http
      ↑
HTTP application

Optional integrations used where registered:
  citomni/infrastructure  -> txt, log and other shared services
  citomni/image           -> captchaImage for captcha rendering
  citomni/authenticate    -> identity, roles and auth-aware template helpers
```

`citomni/http` requires `citomni/kernel` but does not require every optional integration. Features depending on another service must have that service registered before use; missing required integrations are not silently emulated.

`citomni/cli` provides the separate CLI transport. Business Operations and Repositories can be shared between HTTP and CLI without embedding request or response handling in them.

---

## Requirements

- PHP and `citomni/kernel`, in the versions that `composer.json` requires.
- PHP `ext-intl` in HTTP mode; `Kernel::boot()` checks this explicitly.
- A writable application `var/` area for the state, cache, log, or nonce features actually used.
- A web server/front controller configured to forward application requests to `public/index.php`.

Depending on the selected features:

- PHP `ext-opcache` is recommended for production performance and supports the OPcache administration actions when available.
- PHP `ext-fileinfo` improves MIME detection for downloads.
- PHP `ext-curl` is needed by `GET /_system/outbound-ip.json`; without it, the endpoint answers that the extension is not available.
- GD and `citomni/image` are needed for image-backed captcha rendering; the image package has its own runtime requirements.
- PHP `ext-mbstring` is useful for Unicode-sensitive operations but is not a declared package requirement.

The package does not declare `citomni/infrastructure`, `citomni/image`, or `citomni/authenticate` as unconditional Composer requirements.

---

## Installation

Install the package as a Composer dependency in an application:

```bash
composer require citomni/http
```

Applications autoload their own code, typically with:

```json
{
  "autoload": {
    "psr-4": {
      "App\\": "src/"
    }
  }
}
```

Then rebuild the autoloader if needed:

```bash
composer dump-autoload -o
```

The HTTP baseline comes from `\CitOmni\Http\Boot\Registry` through CitOmni's HTTP-mode application assembly. You do **not** need to copy package source into the application or manually recreate its baseline service and route maps.

The package includes an installer manifest and scaffolds for the app's `public/`, `config/`, `src/Http/`, `templates/`, and supporting server/runtime files. Installation of these scaffolds is handled through CitOmni's installer workflow; **`composer require` alone is not a promise that those application files are materialized**.

For existing applications, inspect the scaffold files under `install/scaffold/` and preserve local application configuration. The manifest distinguishes `create-only` files from installer-managed files.

### Application layout

A typical HTTP application uses:

```text
app-root/
├── config/
│   ├── providers.php
│   ├── citomni_cfg.php
│   ├── citomni_http_cfg.php
│   ├── citomni_http_cfg.dev.php
│   ├── citomni_http_cfg.stage.php
│   ├── citomni_http_cfg.prod.php
│   ├── citomni_http_routes.php
│   ├── citomni_http_routes.dev.php
│   ├── citomni_http_routes.stage.php
│   ├── citomni_http_routes.prod.php
│   ├── services.php
│   └── services_http.php
├── public/
│   └── index.php
├── src/
│   └── Http/
│       ├── Controller/
│       └── Exception/
├── templates/
├── language/
├── var/
│   ├── cache/
│   ├── flags/
│   ├── logs/
│   ├── nonces/
│   ├── secrets/
│   └── state/
└── vendor/
```

Only the files and directories actually needed by the application have to be populated. The package's installer manifest supplies its specific starter files and access restrictions.

---

## Quick start

### HTTP entrypoint

The following is the relevant minimal boot sequence used by the supplied entrypoint scaffolds:

```php
<?php
declare(strict_types=1);

define('CITOMNI_START_NS', hrtime(true));
define('CITOMNI_ENVIRONMENT', 'dev');
define('CITOMNI_PUBLIC_PATH', __DIR__);
define('CITOMNI_APP_PATH', dirname(__DIR__));

require CITOMNI_APP_PATH . '/vendor/autoload.php';

\CitOmni\Http\Kernel::run(__DIR__);
```

Use `stage` or `prod` in the corresponding deployed entrypoint. For a non-development environment, define an absolute `CITOMNI_PUBLIC_ROOT_URL` early or configure an absolute `http.base_url`.

### Declare a route

In `config/citomni_http_routes.php`:

```php
<?php
declare(strict_types=1);

return [
	'/hello' => [
		'controller' => \App\Http\Controller\HelloController::class,
		'action' => 'index',
		'methods' => ['GET'],
	],
];
```

### Implement its controller

In `src/Http/Controller/HelloController.php`:

```php
<?php
declare(strict_types=1);

namespace App\Http\Controller;

use CitOmni\Kernel\Controller\BaseController;

class HelloController extends BaseController {
	public function index(): void {
		$this->app->tplEngine->render('public/hello.html@app', [
			'title' => 'Hello from CitOmni',
		]);
	}
}
```

In `templates/public/hello.html`:

```html
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>{{ $title }}</title>
</head>
<body>
	<h1>{{ $title }}</h1>
</body>
</html>
```

The `{{ ... }}` expression is **CitOmni TemplateEngine syntax** and is HTML-escaped by default. The route need not specify a template hint when the controller supplies an explicit reference itself.

---

## HTTP kernel and request lifecycle

`\CitOmni\Http\Kernel` exposes:

```php
\CitOmni\Http\Kernel::run(__DIR__);
$app = \CitOmni\Http\Kernel::boot(__DIR__);
```

`run()` performs the complete HTTP request lifecycle and is the normal front-controller entry point. `boot()` returns an HTTP-mode `App` without running the POST-size guard, Fetch Metadata guard, maintenance or route dispatch, useful for controlled integrations or test setup.

Both accept an application root, its `config/` directory, or its `public/` directory as entry path. The `$opts` argument currently exists but is reserved and unused; do not depend on it for hidden boot overrides.

The important runtime order is:

```text
Kernel::run()
  output buffering
  Kernel::boot()
    resolve app/config/public directories
    create App in HTTP mode
    install ErrorHandler
    set PHP to UTC, and configure charset and locale
    require ext-intl
    resolve public root URL
    configure Request trusted proxies
  Request::exceedsPostMaxSize() -> 413 when exceeded
  Fetch Metadata policy      -> 403 when disallowed (optional)
  Maintenance::guard()       -> 503 when blocked
  Router::run()              -> controller or HTTP error
  optional _perf diagnostics
```

The early `post_max_size` check prevents a too-large POST body, discarded by PHP, from later appearing to the application merely as a missing CSRF token or missing form fields. It relies on a valid declared `CONTENT_LENGTH`, applies to POST, and treats nonpositive `post_max_size` as unlimited.

### Public root URL

The canonical URL follows this policy:

1. Preserve an already-defined `CITOMNI_PUBLIC_ROOT_URL`.
2. In `dev`, use an absolute `http.base_url` if configured; otherwise make a best-effort inference from the request.
3. In `stage` and `prod`, require an absolute `http.base_url` if the constant has not already been defined; otherwise throw rather than guess.

Use a trusted, explicit canonical URL for deployments. Avoid a trailing slash. In development, automatic inference is a convenience, not a production security policy.

### Runtime diagnostics

When `?_perf` is present **and the controller action returns to the kernel**, the kernel appends execution time, memory use, and included-file count as an HTML comment. Responses that terminate execution (such as `response->json()`) do not reach that footer. Outside `prod`, the footer can also disclose the included-file list and absolute filesystem paths; restrict diagnostic access in development and staging.

---

## Configuration, service maps, and routes

CitOmni composes three different kinds of runtime data. They should not be conflated.

### Configuration

The merge order for HTTP configuration, from lowest to highest priority, is:

1. `\CitOmni\Http\Boot\Registry::CFG_HTTP`.
2. Provider `CFG_COMMON` and `CFG_HTTP`, in provider registration order.
3. `config/citomni_cfg.php`.
4. `config/citomni_http_cfg.php`.
5. `config/citomni_cfg.{ENV}.php`.
6. `config/citomni_http_cfg.{ENV}.php`.

Associative values are merged by key with later values taking precedence. Lists are replaced rather than accumulated. Configuration is exposed through the read-only `$this->app->cfg` tree; a direct read of an absent key throws `\OutOfBoundsException`. See [Configuration reference](#configuration-reference) for which read form to use.

Example `config/citomni_http_cfg.prod.php`:

```php
<?php
declare(strict_types=1);

return [
	'http' => [
		'base_url' => 'https://example.com',
		'trust_proxy' => false,
		'router_case_insensitive' => false,
	],
	'cookie' => [
		'secure' => true,
		'httponly' => true,
		'samesite' => 'Lax',
		'domain' => null,
	],
	'error_handler' => [
		'render' => [
			'trigger' => 0,
			'detail' => ['level' => 0],
		],
	],
];
```

`null` is meaningful for some keys, for example host-only `cookie.domain` and inferred `cookie.secure`. Never add arbitrary secret values to general configuration just because it is convenient.

### Service definitions

The HTTP service-map precedence is:

1. `\CitOmni\Http\Boot\Registry::MAP_HTTP`.
2. Provider `MAP_COMMON`, then `MAP_HTTP`.
3. `config/services.php`.
4. `config/services_http.php`.

Later definitions override earlier ones. Supported definitions are a class name or a `class`/`options` array. App lazily resolves them once per `App`:

```php
$this->app->request;
$this->app->response;
$this->app->csrf;

$this->app->hasService('csrf');
```

Example service override in `config/services_http.php`:

```php
<?php
declare(strict_types=1);

return [
	'tplEngine' => [
		'class' => \CitOmni\Http\Service\TemplateEngine::class,
		'options' => [
			'trim_whitespace' => false,
		],
	],
];
```

Use provider registration for package integrations. Do not construct or copy the vendor service registry inside each application.

### Route definitions

Routes are assembled separately from configuration:

1. `\CitOmni\Http\Boot\Registry::ROUTES_HTTP`.
2. Provider `ROUTES_HTTP` contributions.
3. `config/citomni_http_routes.php`.
4. `config/citomni_http_routes.{ENV}.php`.

The merged route array is exposed as `$this->app->routes`, **not** `$this->app->cfg->routes`. Routes with the same key merge their associative fields, with later values winning; the `methods` list is replaced as one value. A wholly empty route layer contributes nothing, and neither does an empty nested `'regex' => []`. A route set to `null` is removed, also under `'regex'`, and `'regex' => null` removes every placeholder route.

`config/citomni_http_routes.dev.php` can supply development-only routes without modifying production routing. Route errors are handled by `ErrorHandler`, not by numeric `403`, `404`, or `500` entries in the route table.

---

## Routing

### Exact routes

```php
return [
	'/contact' => [
		'controller' => \App\Http\Controller\ContactController::class,
		'action' => 'index',
		'methods' => ['GET'],
		'template_file' => 'public/contact.html',
		'template_layer' => 'app',
	],
];
```

`controller` is a real FQCN and `action` is the method to invoke (default `index`). Optional `template_file` and `template_layer` entries are supplied to the controller as route configuration; the router does not automatically render them.

### Placeholder routes

Put placeholder patterns in the `regex` bucket:

```php
return [
	'regex' => [
		'/articles/{id}' => [
			'controller' => \App\Http\Controller\ArticleController::class,
			'action' => 'show',
			'methods' => ['GET'],
		],
	],
];
```

The controller receives captures as positional action arguments:

```php
public function show(string $id): void {
	$this->app->tplEngine->render('public/article.html@app', [
		'id' => $id,
	]);
}
```

Built-in placeholder rules:

| Placeholder | Accepted input |
|---|---|
| `{id}` | ASCII digits |
| `{email}` | Address-like ASCII email pattern |
| `{slug}` | ASCII letters, digits, hyphens and underscores |
| `{code}` | ASCII letters and digits |
| Other names | One non-slash path segment |

A matched pattern is **not** permission to trust the capture. Validate IDs, ownership, authorization, and domain constraints in application code. `{id}` also matches `0`, leading zeros and numbers above `PHP_INT_MAX`; [`PositiveInt`](#positive-integers) refuses them.

Exact routes are tested first. Placeholder routes are tested in declaration order, with anchored matching. The router strips the app base prefix, decodes percent-escapes, rejects non-ASCII decoded paths, and normalizes trailing slashes. `http.router_case_insensitive` optionally lowers exact paths and enables case-insensitive regex matching; leave it false in standard deployments.

### HTTP methods and errors

- A route without `methods` defaults to `GET`, `HEAD`, and `OPTIONS`.
- `GET` automatically allows `HEAD`.
- `OPTIONS` is answered by the router with HTTP 204 and an `Allow` header, without running the controller action.
- A disallowed method produces HTTP 405 and an `Allow` header.
- An unmatched route produces HTTP 404.
- A missing controller class or action produces HTTP 500.

`HEAD` is allowed when `GET` is allowed, but the same controller can still execute. Application code should not assume the action itself is skipped for `HEAD`.

**Routing is not a CSRF or authorization middleware.** A route permitting `POST` does not automatically call `$this->app->csrf->verify()`, and a matching path does not imply the caller is authenticated.

---
## Controllers and transport boundaries

An application HTTP controller normally extends `\CitOmni\Kernel\Controller\BaseController`. The base class provides the current App as `$this->app` and accepts the route metadata supplied by the router.

Controllers own input parsing, request validation, HTTP authentication/authorization checks, CSRF handling, and response shaping. They can call a Repository directly for truly trivial CRUD; non-trivial orchestration belongs in an Operation. SQL belongs in Repositories, not controllers or HTTP services.

A controller action should make its output behavior explicit:

```php
<?php
declare(strict_types=1);

namespace App\Http\Controller;

use CitOmni\Kernel\Controller\BaseController;

class StatusController extends BaseController {
	public function index(): void {
		$this->app->response->jsonStatus([
			'up' => true,
			'time' => $this->app->datetime->now('yyyy-MM-dd HH:mm:ss'),
		]);
	}
}
```

`jsonStatus()` terminates the response. For an HTML page, call `tplEngine->render()` instead. There is no `view` service in the current vendor service map, and controller code should not depend on one.

Route metadata such as `template_file` and `template_layer` is available to controller implementations that use it; it is not a directive to the router to render a view automatically.

---

## Request

Access the current HTTP request through `$this->app->request`.

### Input and JSON

```php
$request = $this->app->request;

$method = $request->method();
$search = $request->getString('q') ?? '';
$email = $request->postString('email') ?? '';
$page = PositiveInt::parse($request->input('page', null, 'get')) ?? 1; // See Positive integers below.

$hasEmail = $request->hasPost('email');
$filtered = $request->only(['email', 'name'], 'post');
$withoutSecrets = $request->except(['password', '_csrf'], 'post');

$json = $request->json(); // Decoded associative array, or null.
```

| Method | Behavior |
|---|---|
| `method()` | Uppercase method (`GET` by default) |
| `get(?string $key = null)` | One query value or the complete GET map |
| `post(?string $key = null)` | One submitted value or the complete POST map |
| `getString(string $key)` | One query value as it was sent, or `null` when it is missing or not a string |
| `postString(string $key)` | One submitted value as it was sent, or `null` when it is missing or not a string |
| `input(?string $key = null, mixed $default = null, string $source = 'auto')` | GET for GET requests, otherwise POST; explicit `get` or `post` supported |
| `has(string $key)` | Key exists in GET or POST, including an empty value |
| `hasPost(string $key)` | Key exists in POST |
| `only(array $keys, string $source = 'auto')` | Selected keys from one input map |
| `except(array $keys, string $source = 'auto')` | Input map without selected keys |
| `sanitize(string $key, string $method = 'both')` | Trimmed, HTML-escaped string or `null` |
| `json()` | Lazily decoded JSON map, or `null` for invalid/non-JSON input |

Read a text with `getString()` or `postString()`, not with a cast. A client can send any field as a list, because PHP parses `email[]=x` into an array. `(string)` turns that into the text `Array`, with a PHP warning, while the two methods give `null`, as for a missing field. An empty field gives `''`. What `null` leads to is the controller's decision, such as a default through `??` or a field error.

`sanitize()` is **output escaping**, not domain validation or SQL escaping. Validate length, type, range, encoding, and business rules separately. Prefer storing validated, unescaped data and escaping when rendering it.

JSON parsing accepts JSON content types including `application/json` and `+json` media types, reads the raw body once, and preserves large integers as strings where needed. `json()` returning `null` is not by itself a detailed error report; distinguish an expected object from empty, invalid, or unexpected input in your controller.

Native PHP file uploads arrive in `$_FILES`; `Request::hasFile()` is not part of the currently active API. For validated intake and storage of uploaded files, use [`citomni/upload`](https://github.com/citomni/upload).

### Positive integers

Query parameters, form fields and route captures arrive as text. `\CitOmni\Http\Util\PositiveInt` reads an id, a version or a page number from it:

```php
use CitOmni\Http\Util\PositiveInt;

$articleId = PositiveInt::parse($this->app->request->get('id'));

if ($articleId === null) {
	$this->app->errorHandler->httpError(404, ['reason' => 'article_not_found']);
}
```

`parse()` accepts one form of a number: ASCII digits without a leading zero, from `1` to `PHP_INT_MAX`. Everything else gives `null`, such as `0`, `007`, `+7`, `7.0`, `7abc`, a number above `PHP_INT_MAX`, an array or a missing value. It corrects nothing, unlike `(int)`, which reads `7abc` as `7`. What an invalid value leads to is the controller's decision, such as a 404, a field error or a default through `??`.

`parse()` reads text, so every number in a JSON body gives `null`. `Request::json()` decodes it as an int or a float, and keeps an integer outside PHP's range as a string. For a positive int from JSON, check both the type and the value: `\is_int($value) && $value > 0`.

### Headers, client information, and URLs

```php
$request = $this->app->request;

$type = $request->contentType();
$token = $request->header('Authorization');
$agent = $request->getUserAgent();
$ip = $request->ip();

$path = $request->pathFromAppRoot();
$query = $request->queryString();
$absolute = $request->fullUrl();
$secure = $request->isHttps();
```

Other accessors include `headers()`, `cookie()`, `server()`, `referer()`, `scheme()`, `host()`, `port()`, `uri()`, `pathRaw()`, `queryAll()`, `baseUrl()`, `isSecure()`, and `isAjax()`. `getClientIp()` is an alias of `ip()`.

`pathRaw()` gives the raw path portion; `pathFromAppRoot()` gives the app-relative path, which is usually what application controllers need. Do not assume this automatically performs input authorization or normalizes arbitrary user-controlled paths.

### Trusted proxies

Proxy trust is **off** by default. To enable it behind a reverse proxy, configure both the switch and explicit trusted peer IPs/CIDRs:

```php
return [
	'http' => [
		'base_url' => 'https://example.com',
		'trust_proxy' => true,
		'trusted_proxies' => ['10.0.0.0/8', '192.168.0.0/16'],
	],
];
```

Only when the actual connection peer is trusted does the request service use relevant proxy-provided client, scheme, host, or port information. For `X-Forwarded-For`, it walks the chain from the trusted proxy side. A non-public IP can resolve to `unknown` rather than being treated as an Internet client; CLI requests may report `CLI`.

An empty `trusted_proxies` array means trust none. Do not accept arbitrary forwarded headers from public clients, and keep all real proxy hops represented accurately.

`setTrustedProxies(array $proxies)` and `getTrustedProxies()` can modify or inspect the request-local whitelist programmatically. Prefer deployment configuration when a fixed reverse-proxy topology is known.

### POST body size guard

The request exposes three cheap metadata accessors:

```php
$bytes = $this->app->request->contentLength();
$limit = $this->app->request->postMaxSize();
$tooLarge = $this->app->request->exceedsPostMaxSize();
```

`contentLength()` is the declared length or `null`, and `postMaxSize()` resolves PHP's configured byte limit. `exceedsPostMaxSize()` avoids reading the body and is used by `Kernel::run()` before CSRF verification or routing. Oversized declared POST submissions become **HTTP 413**, not misleading empty-form or CSRF failures.

A missing or malformed `CONTENT_LENGTH` cannot provide that early determination; actual transfer limits still depend on the web server and PHP runtime.

---

## Response

`$this->app->response` emits transport output without requiring each controller to write headers and terminate execution manually.

### Status, headers, redirects

```php
$response = $this->app->response;

$response->setStatus(202);
$response->setHeader('X-Request-Mode', 'accepted');
$response->noCache();
$response->noIndex();

$response->redirect('/member/overview', 303);
```

The example's final redirect terminates execution; call the earlier header helpers only when appropriate for the same response. An app-local single-slash path is resolved relative to `CITOMNI_PUBLIC_ROOT_URL`. Fully qualified external destinations are permitted, so **never pass an unvalidated user-supplied return URL to `redirect()`**.

`memberHeaders(bool $noIndex = true, bool $allowExternal = true)` and `adminHeaders()` add bundled hardening headers for their respective page types. They are presets, not a substitute for validating what is rendered or protecting private endpoints.

### JSON and Problem Details

```php
$this->app->response->json([
	'items' => [],
]);

$this->app->response->jsonStatus([
	'id' => 42,
	'created' => true,
], 201);

$this->app->response->jsonProblem(
	'Validation failed',
	422,
	'Email is required.',
	'about:blank',
	['errors' => ['email' => ['Required field']]],
);
```

| Method | Output |
|---|---|
| `json(array $data, bool $di = false)` | JSON with current/default HTTP status; terminates |
| `jsonNoCache(array $data, bool $di = false)` | JSON with no-cache headers; terminates |
| `jsonStatus(array $data, int $statusCode = 200, bool $di = false)` | JSON with explicit status; terminates |
| `jsonStatusNoCache(array $data, int $statusCode = 200, bool $di = false)` | Explicit status and no-cache; terminates |
| `jsonProblem(string $title, int $status, string $detail = '', string $type = 'about:blank', array $extra = [], bool $di = false)` | `application/problem+json` with protected core fields; terminates |
| `text(string $body, int $statusCode = 200)` | Text response; terminates |
| `html(string $html, int $statusCode = 200)` | HTML response; terminates |
| `download(string $path, ?string $downloadName = null)` | Streams a local file; terminates |

The JSON methods use `JSON_THROW_ON_ERROR` with unescaped Unicode and slashes. The optional `$di` flag enables pretty printing for inspection. `jsonProblem()` preserves core problem fields against conflicting `$extra` members and adds the request URI as the `instance` where possible.

Do not call one of the terminating methods and then expect subsequent controller statements to execute. For downloads, always resolve and authorize the **server-owned path** before calling `download()`; a safe `Content-Disposition` filename is not file access control.

### Writing the body yourself

For a body that no method writes, such as a stream, call `discardOutput()` before its headers. It discards what the request has printed, which would otherwise come before the body and make `Content-Length` wrong:

```php
$response = $this->app->response;

$response->discardOutput();
$response->setHeader('Content-Type', 'application/pdf');
$response->setHeader('Content-Length', (string)$size);
\fpassthru($stream);
exit;
```

Use it instead of a loop around `ob_end_clean()`. PHP cannot remove every output buffer, and a loop until `ob_get_level()` is 0 never ends on one that it cannot. `discardOutput()` stops there, after emptying the buffer when PHP allows it. When output is still left, it throws, so the client gets an error instead of a damaged file with status 200.

---

## TemplateEngine

The current template service is **`$this->app->tplEngine`**, not `$this->app->view`.

### Explicit template references

```php
$this->app->tplEngine->render('public/home.html@app', [
	'title' => 'Home',
	'articles' => $articles,
]);

$html = $this->app->tplEngine->renderToString('mail/notice.html@app', [
	'subject' => $subject,
]);
```

References use `relative/path@layer`. `app` resolves to the app's `templates/` directory. Provider packages can register additional layers such as `citomni/http` or `citomni/authenticate` through `view.template_layers`. Template lookup is explicit and fails when the reference, layer, or file is invalid.

`render()` outputs markup; `renderToString()` captures it and returns a string. Neither method selects an implicit controller template. Do not use Twig syntax simply because certain delimiters resemble it.

### Supported template syntax

```html
{% extends "layouts/main.html@app" %}

{% block content %}
	<h1>{{ $title }}</h1>

	{% if $articles %}
		<ul>
		{% foreach ($articles as $article) %}
			<li>{{ $article['title'] }}</li>
		{% endforeach %}
		</ul>
	{% else %}
		<p>No articles yet.</p>
	{% endif %}

	{% include "shared/footer.html@app" %}
{% endblock %}
```

And in `templates/layouts/main.html`:

```html
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"></head>
<body>
	{% yield content %}
</body>
</html>
```

The compiler supports explicit `{% extends %}`, `{% block %}`/`{% endblock %}`, `{% yield %}`, `{% include %}`, `{% if %}`/`{% elseif %}`/`{% else %}`/`{% endif %}`, `{% foreach %}`/`{% endforeach %}`, `{% set %}`, and `{# ... #}` comments, subject to its documented grammar. Blocks are not a general-purpose nested parser; use the package's tested idioms.

| Expression | Treatment |
|---|---|
| `{{ $title }}` | HTML-escaped output |
| `{{{ $trustedHtml }}}` | Raw output; caller is responsible for safety |
| `{% include "file.html@app" %}` | Compile and include an explicit partial |
| `{% include $block['template'] %}` | Include the partial whose reference the expression yields, chosen when the template runs |
| `{% extends "layout.html@app" %}` | Inherit an explicit layout |
| `{? ... ?}` and `{?= ... ?}` | Optional inline PHP, controlled by `view.allow_php_tags` |

**Templates are trusted executable source, not a sandbox for user-provided templates.** The default `view.allow_php_tags` is `true`. Set it to `false` if inline PHP tags are not needed, and never allow an untrusted user to choose arbitrary template sources, expressions, or raw HTML.

### Compile-time and runtime includes

A quoted reference is a compile-time include: the partial's source is inserted into the including template when it compiles, so it becomes part of that generation and its dependencies. Circular includes and more than 16 nested levels are rejected.

Any other expression is a runtime include, resolved each time the directive runs. It is meant for partials chosen by data, such as one template per content block:

```html
{% foreach ($blocks as $block) %}
	{% include $block['template'] %}
{% endforeach %}
```

- The expression is native PHP and must yield a `path@layer` reference. One that starts with a string literal goes in parentheses: `{% include ("blocks/" . $type . ".html@app") %}`.
- The partial is compiled and cached on its own and runs in the including template's scope, so both share their variables, as with a compile-time include. It may extend a layout.
- Its sources are checked on every run, and it is not a dependency of the including template. A missing or invalid reference fails when the directive runs.
- No depth limit or circular check applies, so a partial can include itself, for example to render a tree. A recursion that never ends runs until PHP stops it.
- Take the reference from code or cfg, never from request data or other untrusted input.

### Globals and template helpers

The engine supplies common scalar globals such as `app_name`, `base_url`, `public_root_url`, `language`, `charset`, `marketing_scripts`, `csrf_protection`, `captcha_protection`, `honeypot_protection`, `form_action_switching`, and the `env` map.

Available helper closures include:

| Helper | Purpose |
|---|---|
| `$txt()` | Localized text; requires infrastructure `txt` |
| `$dt()` | A stored moment in the app's local time, and a date as it is; see [Localized date and time](#localized-date-and-time) |
| `$dtLocal()` | The value of a `_local` column, as it was typed |
| `$dtNow()`, `$dtMonth()`, `$dtWeekday()` | The current local time, and the names of months and weekdays |
| `$url()` | App-local URL construction |
| `$asset()` | Public asset URL and optional version query |
| `$hasService()`, `$hasPackage()` | Registered capability checks |
| `$csrfField()` | Complete CSRF hidden input |
| `$captchaField()`, `$captchaUrl()` | Captcha hidden input and image URL |
| `$currentPath()` | Current app-relative path |
| `$icon()`, `$hasIcon()` | Layered inline SVG lookup |
| `$auth()`, `$role()` | Optional identity/role integration |

Example form template:

```html
<form method="post" action="/contact">
	{{{ $csrfField() }}}
	<label for="email">Email</label>
	<input id="email" type="email" name="email" required>
	<button type="submit">Send</button>
</form>
```

Use **triple braces only for the already-escaped hidden-field helper output** and other explicitly trusted markup. Double braces are the normal default for content such as names, titles, and form values.

Missing optional integrations are not interchangeable with missing security checks. For example, `$txt()` fails explicitly without the required infrastructure registration; CSRF and captcha helpers can return an empty string when their service is unavailable or disabled, so **controller-side verification still matters**.

### Path-scoped view variables

The actual current `view.vars` shape is an associative map **keyed by the variable name**:

```php
return [
	'view' => [
		'vars' => [
			'campaign' => [
				'type' => 'static',
				'source' => ['headline' => 'Summer offers'],
				'include' => ['/offers/*'],
			],
			'header' => [
				'type' => 'dynamic',
				'source' => [
					'service' => 'sitewide',
					'method' => 'header',
				],
				'include' => ['*'],
				'exclude' => ['/admin/*'],
			],
		],
	],
];
```

`static` injects its `source` value directly. `dynamic` resolves a callable, a constructed class, or a registered service and obtains its result when applicable. Include/exclude patterns can be app paths, wildcard/glob patterns, or supported `~...~` regular expressions.

The variable precedence is **controller render data**, then matching scoped variables, then globals/helpers. Dynamic providers are evaluated on applicable renders, not treated as persistent cached data. Invalid providers fail fast.

### Compilation and caching

`view.cache_enabled` defaults to `true`. The engine compiles trusted template sources into PHP and reuses fresh, content-addressed compiled generations beneath `var/cache/`; manifests track source and dependency freshness. Concurrent compilation is coordinated using locks and atomic publication.

Setting `view.cache_enabled` to `false` disables **warm reuse**, not compilation itself. Every render still compiles to executable PHP and needs a writable cache directory. The default production setting therefore avoids repeated compile work.

`view.trim_whitespace`, `view.remove_html_comments`, and `view.allow_php_tags` control optional markup behavior. `view.asset_version` is used by `$asset()`, and `view.marketing_scripts` is a trusted raw snippet rather than automatically sanitized text.

For `dev` and `stage` diagnostics, `?_viewvars` on a request using `render()` can expose the render variables as an escaped HTML comment. The diagnostic is suppressed in `prod`. Limit access to such pages because rendered variables can include application data.

---

## Global Fetch Metadata policy

`Kernel::run()` can reject requests from contexts the app does not expect, before
maintenance, routing and controller construction. The decision uses the browser's Fetch
Metadata request headers (`Sec-Fetch-Site`, `Sec-Fetch-Mode`, `Sec-Fetch-Dest`). It covers
every request that reaches the kernel, including GET. Files the web server serves
directly, and integrations that only call `Kernel::boot()`, are outside it.

The vendor baseline is off. Enable it per app in `/config/citomni_http_cfg.php`:

```php
return [
	'security' => [
		'fetch_metadata' => [
			'enabled'         => true,
			'allow_same_site' => false,
			'allow_missing'   => true,
		],
	],
];
```

| Request | Decision |
|---|---|
| `Sec-Fetch-Site: same-origin` or `none` | Continue. |
| `same-site` | Continue when `allow_same_site` is true; otherwise as `cross-site`. |
| No or an unknown `Sec-Fetch-Site` | Continue when `allow_missing` is true; otherwise only an exemption admits it. |
| `cross-site` GET/HEAD with `Sec-Fetch-Mode: navigate` and `Sec-Fetch-Dest: document` | Continue: links and other top-level navigations from other sites. |
| A matching exemption (path and method) | Continue to routing. |
| Anything else | 403 through the ErrorHandler; request log reason `fetch_metadata_rejected`. |

Header values are compared case-insensitively, as in the CSRF layer. Kernel handles the
switch, the `same-origin`/`none` fast path and the 403. Every other decision is made by
`Policy\FetchMetadataPolicy`, which is only instantiated for requests that need it.

- `allow_same_site` is false by default: sibling subdomains (a stage host, for example)
  are not trusted unless the app says so.
- `allow_missing` is true by default: older browsers and server-to-server callers send
  no Fetch Metadata, and those requests get no protection from this policy. With
  `allow_missing => false`, server-to-server callers such as DevKit's signed `/_system`
  webhooks need an exemption.
- Clients outside browsers can send any header. The policy protects users' browsers
  against other sites, not the app against arbitrary clients; authentication,
  authorization and CSRF verification remain necessary.

### Exemptions

Providers and the app add named rules. Named maps merge, so every package can add its own
without replacing the others:

```php
return [
	'security' => [
		'fetch_metadata' => [
			'exempt' => [
				'payment_return' => [
					'path'    => '/payments/return',
					'match'   => 'exact',
					'methods' => ['POST'],
				],
				'public_widget' => [
					'path'    => '/widgets/public',
					'match'   => 'prefix',
					'methods' => ['GET', 'HEAD'],
				],
			],
		],
	],
];
```

- A rule has `path`, `match` (`exact` or `prefix`) and `methods`; other keys (a note, for
  example) are ignored. `false` removes an inherited rule by name. A list instead of a
  named map is refused.
- `exact` matches the path, ignoring a trailing slash as Router does. `prefix` matches the
  path and every path below it, never a sibling: `/widgets/public` does not cover
  `/widgets/public-evil`. A prefix of `/` covers every path for its methods.
- Methods are uppercase names. Only the listed methods pass; HEAD and OPTIONS are not added.
- Paths are decoded app paths as routes are written: no query, fragment, `%`, backslash,
  space, `//` or dot segments. Matching uses `Util\RoutePath`, the resolution Router uses
  (mount path, one decoding pass, trailing slash, `http.router_case_insensitive`), so a
  rule and the route that serves the request always see the same path.
- Rules are validated whenever the exemptions are consulted. An invalid rule is a
  `\RuntimeException`, also when another rule would match.
- An exemption only bypasses this policy. Routing, method negotiation, authentication and
  CSRF verification still apply. Keep exempt paths for endpoints that are meant to be
  reached from other sites; callbacks still need their own verification.

### Caching, CSRF and deployment

- When the policy is on, every response carries
  `Vary: Sec-Fetch-Site, Sec-Fetch-Mode, Sec-Fetch-Dest`, appended to existing values. Do
  not replace `Vary` later on cacheable responses, and expire shared-cache entries from
  before the policy was switched on.
- `security.csrf.fetch_metadata` is a separate check inside explicit CSRF verification.
  `security.csrf.trusted_origins` does not apply here: a trusted cross-site partner needs
  an exemption. Exemptions skip no CSRF verification. The CSRF origin layer treats
  `Origin: null` as absent and then falls back to the Referer on HTTPS.
- Keep GET and HEAD free of state changes: cross-site top-level navigations are allowed.
- A compiled config from before this version has no `security.fetch_metadata` node, and
  the policy then counts as off. That keeps the `/_system/reset-cache` webhook, which
  rebuilds the config, working during a deploy. After deploying, rebuild the config
  (`php bin/citomni cache:warm`, or the webhook) and check that a cross-site request is
  refused:

  ```bash
  curl -s -o /dev/null -w '%{http_code}\n' -H 'Sec-Fetch-Site: cross-site' \
    -H 'Sec-Fetch-Mode: no-cors' -H 'Sec-Fetch-Dest: image' https://www.example.com/
  # 403
  ```

- `Policy\FetchMetadataPolicy` and `Util\RoutePath` are new classes: refresh an
  authoritative Composer classmap, and follow the app's OPcache policy.

---

## CSRF protection

The public service is `$this->app->csrf`. The service formerly exposed as `security` is **not registered** in the current vendor map.

### Protect state-changing actions

For a normal form, include the hidden token in the HTML and verify the POST in its controller action:

```php
public function submit(): void {
	if (!$this->app->csrf->verify()) {
		$this->app->flash->error('The form expired. Please try again.');
		$this->app->response->redirect('/contact', 303);
	}

	// Validate input and delegate the business operation here.
	$this->app->flash->success('The request was accepted.');
	$this->app->response->redirect('/contact', 303);
}
```

This assumes the route explicitly allows `POST`. CSRF verification is **not injected automatically by the router**, even if `security.csrf.enabled` is `true`.

For JSON/API controllers, the throwing variant allows a typed mapping to HTTP 403:

```php
use CitOmni\Http\Exception\CsrfVerificationException;

try {
	$this->app->csrf->requireValid();
} catch (CsrfVerificationException $e) {
	$this->app->response->jsonProblem('Forbidden', 403, 'CSRF verification failed.');
}
```

The exception contains a `CsrfFailureReason`. **Unhandled exceptions are not inherently converted to 403 by the HTTP error handler**; handle the exception explicitly when your endpoint contract requires that status.

### Header-based requests

JavaScript can submit the token via the configured `X-CSRF-Token` header:

```html
<meta name="csrf-token" content="{{ $csrfToken }}">
```

In this example `$csrfToken` must be supplied by the controller, for example with `$this->app->csrf->token()`.

```javascript
const token = document.querySelector('meta[name="csrf-token"]').content;

const response = await fetch('/api/profile', {
	method: 'PATCH',
	credentials: 'same-origin',
	headers: {
		'Content-Type': 'application/json',
		'X-CSRF-Token': token,
	},
	body: JSON.stringify({ displayName: 'Example' }),
});
```

The header takes precedence over form submission. For `PUT`, `PATCH`, and `DELETE`, send the token as a header; the form-field fallback is for POST. A valid token does not replace authentication or authorization.

### Verification layers and lifecycle

The enabled verification layers are evaluated together:

1. Fetch Metadata (`Sec-Fetch-Site`) to reject disallowed cross-site contexts.
2. Origin checking, with controlled Referer fallback for HTTPS and configured trusted origins.
3. Session-bound CSRF token checking for protected HTTP methods.

The default protected methods are `POST`, `PUT`, `PATCH`, and `DELETE`; safe methods pass without CSRF token verification. The current baseline uses 32 random token bytes and masks exposed tokens so successive `token()` calls need not return the same string even though they verify against the same session secret.

```php
$token = $this->app->csrf->token();
$field = $this->app->csrf->htmlField();
$allowed = $this->app->csrf->verify();
$this->app->csrf->rotate();
$this->app->csrf->clear();
```

`token()` and `htmlField()` create a session secret lazily and can start a session. **Verification never creates a new session solely to check a missing token**, avoiding a write on anonymous bad requests. `rotate()` invalidates previously issued tokens; `clear()` removes the token from any existing session without starting a new one.

The `security.csrf.rotate_on_login`/`rotate_on_logout` switches express integration policy; actual privilege-transition handling belongs to the authentication flow, not an automatic CSRF router hook.

### CSRF configuration

Configure under `security.csrf`, not the former top-level `security.csrf_protection` or `csrf_field_name` keys:

```php
return [
	'security' => [
		'csrf' => [
			'enabled' => true,
			'field_name' => '_csrf',
			'header_name' => 'X-CSRF-Token',
			'protect_methods' => ['POST', 'PUT', 'PATCH', 'DELETE'],
			'mask_tokens' => true,
			'origin_check' => true,
			'fetch_metadata' => [
				'enabled' => true,
				'allow_same_site' => true,
			],
		],
	],
];
```

Additional keys include `session_key`, `token_bytes`, `referer_fallback_on_https`, `allow_missing_origin_on_http`, `trusted_origins`, `rotate_on_login`, `rotate_on_logout`, `log_failures`, and `log_channel`.

Treat `trusted_origins` as a tightly controlled list. Don't disable protection because an application is behind a proxy; fix the canonical URL and proxy trust configuration first.

---

## Sessions

`$this->app->session` wraps native PHP sessions with explicit read/write and rotation semantics.

```php
$session = $this->app->session;

$selected = $session->get('selected_workspace');
if (!$session->has('selected_workspace')) {
	$session->set('selected_workspace', 42);
}

$sessionId = $session->id();
$isActive = $session->isActive();

$session->remove('selected_workspace');
```

| Method | Semantics |
|---|---|
| `start()` | Explicitly start a session |
| `isActive()` | Whether a native PHP session is active |
| `id()` | Active ID or `null`, without starting a session |
| `get(string $key)` | Resume an existing session, but never create a new one |
| `has(string $key)` | Check an existing session without creating one |
| `set(string $key, mixed $value)` | Start when necessary and store the value |
| `remove(string $key)` | Remove from an existing session, without creating one |
| `regenerate(bool $deleteOld = true)` | Rotate the session ID; throws on failure |
| `destroy(bool $forgetCookie = true)` | Destroy current session and optionally expire cookie; throws on failure |

The session is **lazy**, but not magically short-lived. Its storage retention is configured using `session.gc_maxlifetime` (default 1440 seconds), which is **not** an authenticated user's idle timeout. Login expiration and other identity policies belong to `citomni/authenticate`.

Rotate the session ID after login or privilege escalation:

```php
$this->app->session->regenerate(true);
$this->app->csrf->rotate();
```

Use such calls at a real privilege boundary in the application/authentication flow. Rotation and deletion fail fast, rather than silently preserving an insecure old ID after an unsuccessful security-critical operation. Deleting old sessions immediately can cause concurrent requests using the old ID to see an empty session; the auth workflow must account for this.

### Session cookie policy

The session cookie gets its default scope and attributes from the `cookie` service, with `session.cookie_*` overrides. Its lifetime is always a **browser-session cookie** and `HttpOnly` stays enabled even if the shared application-cookie default is overridden.

```php
return [
	'session' => [
		'name' => 'CITSESSID',
		'save_path' => CITOMNI_APP_PATH . '/var/state/php_sessions',
		'gc_maxlifetime' => 1440,
		'gc_probability' => 1,
		'gc_divisor' => 1000,
		'use_strict_mode' => true,
		'use_only_cookies' => true,
		'lazy_write' => true,
		'cookie_secure' => null,
		'cookie_httponly' => true,
		'cookie_samesite' => null,
		'cookie_path' => null,
		'cookie_domain' => null,
	],
];
```

A `null` cookie override inherits the shared cookie policy. `cookie_domain => ''` explicitly requests host-only behavior. The removed `rotate_interval` and `fingerprint` policies are rejected when enabled; use explicit rotation at known authentication transitions instead.

For a custom `save_path`, ensure the directory exists and is private and writable by the PHP process. The supplied `gc_probability` avoids relying on Linux distribution cleanup jobs that do not know about the app's private session directory.

---

## Cookies

`$this->app->cookie` is the shared resolver for application cookie attributes and the session-cookie baseline.

```php
$cookie = $this->app->cookie;

$cookie->set('display_mode', 'compact', [
	'ttl' => 30 * 86400,
	'samesite' => 'Lax',
]);

$mode = $cookie->get('display_mode', 'normal');
$exists = $cookie->has('display_mode');
$cookie->delete('display_mode');
```

`set()` and `delete()` return `bool` (the result of PHP accepting the cookie header), not a guarantee that a browser saved or deleted it. For deletion to work reliably, the domain and path should match the original cookie's scope.

`get()` and `has()` treat an array-shaped input cookie as absent rather than coercing it into a string. An accepted write is reflected in the request-local `$_COOKIE` view when the cookie scope matches the current request.

### Defaults and attributes

```php
return [
	'cookie' => [
		'secure' => null,
		'httponly' => true,
		'samesite' => 'Lax',
		'path' => '/',
		'domain' => null,
	],
];
```

`secure => null` infers whether the application URL/request uses HTTPS, with proxy awareness. `domain => null` means **host-only**, not automatic sharing across subdomains. An explicit domain should be set only when cross-subdomain cookie access is intended.

`attributes(array $overrides = [])` returns normalized effective attributes; `defaults()` returns the baseline attributes. Supported per-cookie override keys include `ttl`, `expires`, `path`, `domain`, `secure`, `httponly`, and `samesite`.

`SameSite` accepts `Lax`, `Strict`, or `None`; `None` requires `Secure=true` and otherwise throws. Invalid cookie names or attribute values fail fast. If output has already started and headers cannot be changed, the `set()`/`delete()` result can be false.

Use cookies for appropriate client-side preferences, not raw secrets or unprotected authentication decisions. A cookie's content is client-controlled input on subsequent requests.

---

## Flash messages and form state

`$this->app->flash` manages redirect-spanning feedback, retained form input, and field validation errors using the session service.

```php
$this->app->flash->success('Settings saved.');
$this->app->flash->info('Your profile is incomplete.');
$this->app->flash->warning('Review the new options.');
$this->app->flash->error('Please correct the form.');

$this->app->flash->old([
	'email' => $this->app->request->postString('email') ?? '',
]);

$this->app->flash->fieldErrors([
	'email' => ['Enter a valid email address.'],
]);

$this->app->response->redirect('/profile', 303);
```

On the redirected GET request:

```php
$flash = $this->app->flash->pullAll();
$messages = $flash['msg'];
$oldInput = $flash['old'];
$fieldErrors = $flash['err'];
```

The service also offers `set(key, message)`, `add(key, message)`, `take(key)` (consume one message bucket), `peek(key)`, `peekAll()`, `oldValue(key, default)`, `hasOld(key)`, `keep()` (preserve across the next `pullAll()`), `clear()`, `forgetMsg(key)`, and `forgetOld(keys)`.

Flash writes start a session; reading absent flash information does not create one. The `pullAll()` result groups messages, old input, and field errors separately. `keep()` is a single-shot retention instruction, not a permanent no-consume toggle.

Never copy complete `$_POST` blindly into `old()`. Remove passwords, CSRF tokens, MFA codes, personal secrets, and unusually large data before persisting form input in a session.

---

## Captcha

`$this->app->captcha` owns the **challenge lifecycle**: issue, session persistence, expiration, image lookup, and one-time verification. The actual code generation and raster rendering come from the optional `citomni/image` `captchaImage` service.

The `security.captcha_protection` flag defaults to `true`, but a flag is not an automatic captcha on every form. Enable the route, render fields, and call verification for the forms that require it.

### Register the image route

The image route is **opt-in** in `config/citomni_http_routes.php`:

```php
return [
	'/captcha.png' => [
		'controller' => \CitOmni\Http\Controller\CaptchaController::class,
		'action' => 'image',
		'methods' => ['GET'],
	],
];
```

### Render and verify a challenge

```html
<form method="post" action="/contact">
	{{{ $csrfField() }}}
	{{{ $captchaField() }}}
	<img src="{{ $captchaUrl() }}" alt="Captcha challenge">
	<label for="captcha">Enter the characters</label>
	<input id="captcha" name="captcha" required>
	<button type="submit">Send</button>
</form>
```

Then check both defenses in the POST action:

```php
public function submit(): void {
	if (!$this->app->csrf->verify()) {
		$this->app->response->jsonProblem('Forbidden', 403, 'CSRF verification failed.');
	}

	if (!$this->app->captcha->verify()) {
		$this->app->response->jsonProblem('Forbidden', 403, 'Captcha verification failed.');
	}

	// Continue with input validation and the application operation.
	$this->app->response->json(['accepted' => true]);
}
```

This JSON response is only an example; an HTML application may instead put a flash message in the session and redirect. Do not use this image-only captcha as the only anti-abuse control for an exposed, high-value endpoint; use appropriate rate limiting and accessibility alternatives.

### Service contract

```php
$id = $this->app->captcha->issue();
$current = $this->app->captcha->current();
$field = $this->app->captcha->htmlField();
$imageUrl = $this->app->captcha->imagePath();

$image = $this->app->captcha->image($this->app->request->get('id'));
$valid = $this->app->captcha->verify();
```

`image()` returns rendered PNG metadata and bytes, or `null` for an unknown, expired, or malformed challenge. It does not create a new session for a browser without a session cookie. Repeated image loads reuse the challenge's stored render seed rather than producing different pictures for one code.

`verifyAnswer(string $id, string $answer)` allows explicit verification independently of POST fields. A challenge is consumed after **one** submitted answer, whether correct or incorrect. The default lifetime is 1200 seconds and at most five challenges can be pending per session, permitting multiple tabs without an unlimited state build-up.

Defaults are configured under `security.captcha`:

```php
return [
	'security' => [
		'captcha' => [
			'session_key' => '_captcha',
			'ttl' => 1200,
			'max_pending' => 5,
			'id_field' => 'captcha_id',
			'answer_field' => 'captcha',
			'image_path' => '/captcha.png',
		],
	],
];
```

The `captcha` array belongs **inside** `security`, not at the configuration root. Captcha image rendering will fail explicitly when the required `captchaImage` service is absent.

---

## Webhook authentication

`$this->app->webhooksAuth` verifies **inbound** signed webhook requests. It does not send webhooks, create keys in application code, or silently authorize incoming traffic.

The feature is disabled by default and requires explicit configuration of a readable secret file and writable nonce directory when enabled.

### Configure the verifier

In an appropriate application configuration overlay:

```php
return [
	'webhooks' => [
		'enabled' => true,
		'secret_file' => CITOMNI_APP_PATH . '/var/secrets/webhooks.secret.php',
		'allowed_ips' => ['203.0.113.10'],
		'ttl_seconds' => 300,
		'ttl_clock_skew_tolerance' => 60,
		'bind_context' => true,
	],
	'nonce' => [
		'dir' => CITOMNI_APP_PATH . '/var/nonces',
	],
];
```

Keep the real secret **outside source control**. The `secret_file` is a side-effect-free PHP file returning the expected array:

```php
<?php
declare(strict_types=1);

return [
	'secret' => 'REPLACE_WITH_A_LONG_RANDOM_HEX_STRING',
	'algo' => 'sha256',
];
```

The string shown is only a placeholder and **will not** work as a valid configured secret. Use a cryptographically random hexadecimal key appropriate for the selected HMAC algorithm, such as 64 random hex characters for SHA-256. The verifier **lowercases the hexadecimal text** and uses that text as the HMAC key; clients should sign with the same lowercase hex string. Do **not** use `hex2bin()` on the key when implementing this protocol: That would create a different signature.

`webhooks.algo` defaults to `null`, allowing the secret file to choose `sha256` or `sha512`, then falling back to `sha256`. A configured algorithm overrides the secret-file selection. A non-empty `webhooks.allowed_ips` list restricts sources by exact IP or CIDR; an empty list disables only the IP check, **not** the signature requirement.

### Guard an endpoint

```php
public function receive(): void {
	$rawBody = $this->app->webhooksAuth->requireOrAbort();

	$payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
	if (!is_array($payload)) {
		$this->app->response->jsonProblem('Invalid payload', 400);
	}

	// Validate the payload and delegate processing to an Operation.
	$this->app->response->json(['ok' => true]);
}
```

`requireOrAbort()` responds with HTTP **404 by default** on authentication failure to avoid revealing an endpoint's presence. Pass another status only if the endpoint requires it. The method returns the exact authenticated raw body on success; avoid reconstructing signed data from decoded JSON.

Other public methods:

| Method | Contract |
|---|---|
| `verify(): bool` | Return success/failure without throwing verification failure |
| `requireValid(): string` | Return verified raw body or throw `WebhooksAuthVerificationException` |
| `requireOrAbort(int $failureStatus = 404): string` | Return verified raw body or render and terminate |
| `isEnabled(): bool` | Whether verification is enabled |
| `getLastFailureReason()` | Typed reason enum, or `null` after success |
| `getLastError(): ?string` | Stable failure-reason string, or `null` |
| `getRawBody(): string` | Lazily cached incoming body bytes |

There is **no** `setOptions()` or `assertAuthorized()` on the current `WebhooksAuth` service. Configure the verifier through its App configuration and invoke one of the actual verification methods above.

### Request signing protocol

The default required HTTP headers are:

```text
X-Citomni-Timestamp: <CURRENT_UNIX_TIMESTAMP>
X-Citomni-Nonce: 7bd34e66b99e45ca
X-Citomni-Signature: <lowercase hexadecimal HMAC>
```

Use the **actual current Unix timestamp**, not the placeholder shown above. The nonce must be unique within the accepted lifetime and comply with the nonce service's allowed character set.

With default `webhooks.bind_context => true`, calculate the signature over these six lines, joined by a literal newline (`"\n"`) without a trailing newline:

```text
<timestamp>
<nonce>
<UPPERCASE_HTTP_METHOD>
<REQUEST_PATH_WITH_LEADING_SLASH>
<RAW_QUERY_STRING_WITHOUT_QUESTION_MARK>
<LOWERCASE_HEX_SHA256_OF_EXACT_RAW_BODY>
```

Example PHP signing logic for a separate trusted sender:

```php
$timestamp = (string)time();
$nonce = bin2hex(random_bytes(16));
$method = 'POST';
$path = '/_system/maintenance/enable';
$query = '';
$body = '{}';
$secretHexText = strtolower($configuredSharedSecret);

$base = implode("\n", [
	$timestamp,
	$nonce,
	$method,
	$path,
	$query,
	hash('sha256', $body),
]);

$signature = hash_hmac('sha256', $base, $secretHexText);
```

The client must sign **exactly the body bytes it sends**, together with the actual method, request path, and query string as seen by the receiver. Reformatting JSON after signing invalidates the signature. Timestamp/nonce/body and URL canonicalization must agree at both ends.

If `webhooks.bind_context => false`, the signed base is instead:

```php
$base = $timestamp . '.' . $nonce . '.' . $body;
```

The verifier checks timestamp freshness with configured skew, validates the signature using a constant-time comparison, then claims the nonce. It rejects replays and fails closed when the nonce ledger cannot prove single use.

With defaults, a timestamp can be at most 300 seconds old plus 60 seconds tolerance, or 60 seconds into the future. The nonce claim is retained for the full acceptance window (`ttl_seconds + 2 * ttl_clock_skew_tolerance`).

### Nonce replay protection

`$this->app->nonce` can also be used directly for other one-time workflows:

```php
$firstUse = $this->app->nonce->checkAndStore('password-link', $token, 900);
$removed = $this->app->nonce->purgeExpired('password-link', 900, 500);
```

Nonce values are restricted to `A-Z`, `a-z`, `0-9`, `_`, `.`, `:`, and `-`, with a default maximum of 128 bytes. Namespaces are separate, with a more restricted character set. Storage uses a namespaced directory and hashed nonce filenames, with atomic first-writer wins behavior.

A `false` claim result means replay, invalid input, or a storage failure; do **not** interpret it as authorization. Periodic bounded cleanup is opportunistic on normal writes, with explicit `purgeExpired()` available for maintenance jobs. Protect `var/nonces` against web access and ensure all workers which verify the same class of webhooks share the relevant nonce ledger.

---
## Maintenance mode

`$this->app->maintenance` controls a file-backed maintenance flag. `Kernel::run()` calls `guard()` **before routing**, so ordinary requests receive a controlled **HTTP 503** response when maintenance is active, unless the client IP is allowlisted.

The guard sends a `Retry-After` header, no-cache/no-index directives, and a minimal maintenance page. It renders the configured plain-PHP maintenance template if readable, otherwise a built-in fallback. The template gets `$resume_at`, the time when the `Retry-After` has passed, and `$year`, both in the app's local time.

### Reading and changing state

```php
$maintenance = $this->app->maintenance;

$enabled = $maintenance->isEnabled();
$state = $maintenance->snapshot();
$allowedIps = $maintenance->getAllowedIps();
$retrySeconds = $maintenance->getRetryAfter();

$maintenance->setRetryAfter(600)->enable(['203.0.113.10']);
$maintenance->disable();
```

`snapshot()` returns a normalized array containing `enabled`, `allowed_ips`, `retry_after`, and `source` (`flag` or `cfg`). The state is memoized within a request and invalidated after a successful write. `setRetryAfter()` applies to the next flag write, not the already-loaded flag, and is consumed after that write.

`enable()` normalizes the allowlist, appends the current client identifier when valid, and persists the flag atomically. `disable()` persists a disabled flag. Writing can fail with an exception if directories or backups cannot be handled; this is a real operational failure and must not be silently ignored.

The configuration baseline is:

```php
return [
	'maintenance' => [
		'flag' => [
			'path' => CITOMNI_APP_PATH . '/var/flags/maintenance.php',
			'template' => CITOMNI_APP_PATH . '/vendor/citomni/http/templates/public/maintenance.php',
			'allowed_ips' => [],
			'default_retry_after' => 300,
		],
		'backup' => [
			'enabled' => true,
			'keep' => 3,
			'dir' => CITOMNI_APP_PATH . '/var/backups/flags/',
		],
		'log' => [
			'filename' => 'maintenance.json',
		],
	],
];
```

**Important exception:** The maintenance guard bypasses paths starting with `/_system/` so protected remote-recovery operations remain reachable. That prefix also includes public diagnostic routes. The bypass is **not HMAC authentication**: each system endpoint must enforce its own security policy.

### Flag backups

When `enable()` or `disable()` replaces an existing flag file, it first copies that file byte for byte into `maintenance.backup.dir`, provided `enabled` is true and `keep` is above 0. A backup is named after the flag file:

```text
<flag file name>.<Ymd_His>_<microseconds>_<nonce>.bak
maintenance.php.20261010_143000_123456_0a1b2c3d4e5f.bak
```

Date and time are in UTC, the six-digit microseconds come from the same clock reading, and the 12 hex digits are a random nonce that keeps concurrent writes apart. After each backup, all but the `keep` newest backups are deleted.

- `enabled => false`, or a `keep` of 0 or less, writes no backup. Existing backups are left in place.
- `dir` must be a non-empty string and is used as configured. A trailing separator is fine, and a filesystem root stays a root.
- Pruning deletes only names in the form above, plus the `<Ymd_His>_<6 digits>.bak` form written by earlier versions. Other files in the directory are never deleted, even when they start with the flag file name.
- The backup policy is read before anything is written, also while backups are disabled. A `dir` that is not a non-empty string throws `UnexpectedValueException`, and a missing key throws `OutOfBoundsException`. In both cases the flag and its directories are left unchanged.

---

## Error handling and diagnostics

`$this->app->errorHandler` is installed during HTTP boot and owns request-level error handling, exception logging, and fallback error responses.

### Emitting intentional HTTP errors

Controllers can request an error response directly:

```php
if ($article === null) {
	$this->app->errorHandler->httpError(404, [
		'reason' => 'not_found',
	]);
}
```

The error handler renders the terminal response and terminates. Router 404/405 errors and internal HTTP errors flow through the same response machinery. Exceptions and shutdown fatals are also handled independently of the opt-in setting for rendering **non-fatal** PHP warnings/notices.

For an API with a specific JSON error schema, using `response->jsonProblem()` in a controller is often preferable to sending the handler's HTML error page.

### Logging and render policy

The default log directory is `var/logs/`, with JSONL records, size-aware rotation, and retention. HTTP errors are classified into files such as:

```text
http_err_exception.jsonl
http_router_404.jsonl
http_router_405.jsonl
http_router_5xx.jsonl
http_request.jsonl
```

The time in a record, `ts`, is in UTC. A request identifier is available through the `X-Request-Id` response header and associated diagnostic records. The handler limits exception traces and sanitizes sensitive context so ordinary error messages do not expose full secret-bearing request data.

An exception record carries the class, code, message and throw site, the bounded trace, and up to five previous exceptions, direct cause first, each with class, code, message, file and line. The exception code is only logged; the response status comes from `error_handler.status_defaults.exception`.

There are two independent masks:

| Key | Baseline | Meaning |
|---|---|---|
| `error_handler.render.trigger` | `0` | Which non-fatal PHP errors may cause a rendered error response |
| `error_handler.log.trigger` | `E_ALL` | Which active non-fatal PHP errors may be logged |

Uncaught exceptions, shutdown fatals, and explicit terminal HTTP errors still get a response even with `render.trigger = 0`. A non-fatal PHP error is also subject to the process's active `error_reporting()` setting.

`error_handler.render.detail.level` defaults to `0`. Level `1` exposes developer detail **only in `dev`**; production is still restricted. The trace limits under `error_handler.render.detail.trace` bound logged and rendered trace size.

`error_handler.log.trace_args` defaults to `false`: a logged exception trace shows each argument's type, such as `string(15)`, never its value, because arguments can carry passwords and tokens. The dev scaffold sets it to `true`. A parameter marked `#[\SensitiveParameter]` shows no value either way.

The normal error templates are **plain PHP templates** receiving a `$data` array (including status, error ID, request ID, the app's local time as `timestamp`, and optional details). They are not `TemplateEngine` layer references. If the configured template cannot be loaded, the handler attempts the failsafe template and then a minimal inline page. After an out-of-memory fatal, the handler renders the inline page directly.

Example safe production defaults:

```php
return [
	'error_handler' => [
		'render' => [
			'trigger' => 0,
			'detail' => ['level' => 0],
		],
		'log' => [
			'trigger' => E_ALL,
			'trace_args' => false,
			'path' => CITOMNI_APP_PATH . '/var/logs',
			'max_bytes' => 2_000_000,
			'max_files' => 10,
		],
	],
];
```

Avoid putting sensitive identifiers, webhook secrets, raw session content, or unredacted personal information into explicit error context. Log sanitization is a defense in depth, not permission to hand the logger arbitrary secrets.

---

## Built-in system routes

`\CitOmni\Http\Controller\SystemController` supplies runtime diagnostics and protected operations under `/_system/`.

### Public diagnostics

| Method and path | Behavior |
|---|---|
| `GET /_system/ping` | Minimal plain-text liveness signal |
| `GET /_system/health` | Lightweight health response, with the timezone of PHP as `timezone` and that of the app as `timezone_local` |
| `GET /_system/version` | Runtime/package version information |
| `GET /_system/time` | The current time in UTC and in the app's timezone, and the same two timezones |
| `GET /_system/clientip` | Request-resolved client IP as JSON |
| `GET /_system/request-echo` | Controlled request diagnostics |

These are part of the vendor baseline and are not automatically secured by HMAC. Expose only what is appropriate for the deployment; restrict or override diagnostic routes if their information should not be public.

### HMAC-protected operations

| Method and path | Behavior |
|---|---|
| `POST /_system/reset-cache` | Reset application compiled caches and relevant runtime caches |
| `POST /_system/warmup-cache` | Warm supported compiled application caches |
| `GET /_system/upload-limits.json` | Report current upload constraints |
| `GET /_system/outbound-ip.json` | Report the server's outbound IPv4 and IPv6 addresses |
| `GET /_system/maintenance` | Inspect maintenance state |
| `POST /_system/maintenance/enable` | Enable maintenance mode |
| `POST /_system/maintenance/disable` | Disable maintenance mode |

These actions call `webhooksAuth->requireOrAbort()` and return an inconspicuous **404** on invalid/missing authentication. They require a configured secret and valid signed request when webhooks are enabled, including for GET operations. A request method alone does not grant access.

`GET /_system/outbound-ip.json` asks the echo services in cfg `system.outbound_ip` (ipify by default), once over IPv4 and once over IPv6, and reports the address each one saw, or why the lookup failed. That is the address other services see this server's requests come from, such as for an IP allow-list; behind NAT or a load balancer it can differ from the address clients connect to.

`POST /_system/_debug/webhook` is a diagnostic endpoint that runs verification and reports controlled results. Unlike the protected operations above, it is not an invisible 404-only administrative action; avoid exposing it unnecessarily. A successful verification can consume a nonce, just like a normal webhook request.

### Development-only application information

`GET /_system/appinfo.html` and `GET /_system/appinfo.json` are available in `dev` and return 404 outside that environment. They expose App/runtime introspection from the kernel's `AppInfo` facility.

In development, `?raw=1` or `?unredacted=1` requests **unredacted** output. Keep development instances behind appropriate access controls and never expose such diagnostics to arbitrary Internet users.

Because system paths are exempt from the maintenance guard, access rules on individual routes are particularly important during maintenance windows.

---

## Supporting services

The HTTP package includes focused supporting capabilities. They remain transport-friendly utilities; they do not move SQL into HTTP services or decide application workflows.

### Localized date and time

`$this->app->datetime` formats dates and times as localized text with ICU patterns (`ext-intl`). A `datetime` column holds a moment in UTC, and people read times in the zone of cfg `locale.timezone`, so the service reads in the one and shows in the other. [Time](https://github.com/citomni/kernel#time) in citomni/kernel describes the rule. In an app with the timezone `Europe/Copenhagen` and the locale `da_DK`:

```php
$datetime = $this->app->datetime;

$datetime->format('2026-10-10 11:30:00', 'dd-MM-yyyy HH:mm');    // 10-10-2026 13:30
$datetime->format('2026-10-10', 'EEEE d. MMMM yyyy');            // lørdag 10. oktober 2026
$datetime->formatLocal('2026-10-10 20:00:00', 'd. MMMM HH:mm');  // 10. oktober 20:00
$datetime->now('HH:mm');                                         // The current local time
$datetime->month(10, 'full');                                    // oktober
$datetime->weekday(1, 'short');                                  // man.
```

The value decides how `format()` reads it, and where it shows it:

| Value | Read | Shown |
|---|---|---|
| A string with a date and a time of day, as a `datetime` column returns it | In UTC | In the app's timezone |
| A string with a date alone, as a `date` column returns it | As it is | As it is, in every timezone |
| Any other string without a timezone, such as `tomorrow 08:00` | In the app's timezone | In the app's timezone |
| A string that names its timezone, or a `DateTimeInterface` | In its own timezone | In its own timezone |
| A Unix timestamp, or `null` for now | | In the app's timezone |

The third argument names the timezone to show a moment in, and never changes how the value is read. The fourth names a locale. When the clocks go back, an hour comes twice, and each of the two moments is shown with the same local time; the pattern `xxx` adds the offset that tells them apart.

A date is no moment, so no timezone applies to it, not even one in which that day was skipped. The pattern `xxx` says nothing about a date.

`formatLocal()` is for a `_local` column, which holds a local time as it was typed, such as when a concert begins. It shows the value unchanged. An empty text throws `\DateMalformedStringException`.

A template uses the same two through `$dt()` and `$dtLocal()`:

```html
<p>Published {{ $dt($article['published_at'], 'd. MMMM yyyy HH:mm') }}</p>
<p>The concert begins {{ $dtLocal($concert['start_local'], 'd. MMMM yyyy HH:mm') }}</p>
```

Give `format()` and `$dt()` the stored string. `new \DateTimeImmutable($article['published_at'])` has the timezone of PHP, so the object would be shown in UTC.

What a person types in a form is not for this service: `LocalTime` in citomni/kernel reads it as the moment it means, gives a form field its value, and says which day it is.

`month()` takes 1-12, and `weekday()` ISO weekday 1-7. Their forms are `full`, `short`, and `narrow`.

The service caches Intl formatters within the service instance. It returns an empty string when ICU cannot format with the pattern.

### Layered SVG icons

`$this->app->icon` resolves icons from the configured package/application icon files:

```php
$markup = $this->app->icon->get('home');
$exists = $this->app->icon->has('home');
$available = $this->app->icon->ids();

$custom = $this->app->icon->get('dashboard', 'icons', 'app');
```

Methods accept `($id, $file = 'icons', $layer = 'citomni/http')`, with `ids()` omitting the ID argument. Definitions are loaded lazily from the specified layer's `assets/icons/` PHP files. Invalid layers/files or missing icon IDs have explicit package-specific failures.

SVG returned by `get()` is trusted markup. In templates, render it with the `$icon()` helper using raw output only when its definition is trusted:

```html
<span aria-hidden="true">{{{ $icon('home') }}}</span>
```

Do not accept an arbitrary untrusted SVG path, icon file, or markup through this interface.

---

## Configuration reference

The baseline comes from `\CitOmni\Http\Boot\Registry::CFG_HTTP`. The table is an orientation to the real tree, not a replacement for the package's shipped baseline.

| Root | Main settings | Notes |
|---|---|---|
| `http` | `base_url`, `trust_proxy`, `trusted_proxies`, `router_case_insensitive` | Canonical URL, proxies, routing |
| `error_handler` | `render`, `log`, `templates`, `status_defaults` | Response detail, JSONL logs, fallback pages |
| `session` | `name`, `save_path`, GC keys, native session flags, `cookie_*` | Session storage and cookie overrides |
| `cookie` | `secure`, `httponly`, `samesite`, `path`, `domain` | Shared cookie policy |
| `security.fetch_metadata` | `enabled`, `allow_same_site`, `allow_missing`, `exempt` | Optional global pre-dispatch resource isolation |
| `security.csrf` | `enabled`, `field_name`, `header_name`, `session_key`, token and checking options | Explicit controller-side CSRF |
| `security.captcha` | `session_key`, `ttl`, `max_pending`, `id_field`, `answer_field`, `image_path` | Challenge lifecycle |
| `security` | `captcha_protection`, `honeypot_protection`, `form_action_switching` | Feature flags; not automatic router middleware |
| `view` | `template_layers`, `cache_enabled`, `trim_whitespace`, `remove_html_comments`, `allow_php_tags`, `asset_version`, `marketing_scripts`, `vars` | Template compilation and render variables |
| `maintenance` | `flag`, `backup`, `log` | Atomic maintenance flag and recovery |
| `webhooks` | `enabled`, `secret_file`, `ttl_seconds`, `ttl_clock_skew_tolerance`, `allowed_ips`, `algo`, `bind_context`, header and log keys | Signed inbound webhooks |
| `nonce` | `dir`, `max_len`, `purge_probability`, `purge_limit`, `dir_mode`, `file_mode` | Single-use ledger |
| `system.outbound_ip` | `ipv4_url`, `ipv6_url`, `timeout` | Echo services for `/_system/outbound-ip.json` |

Config keys are read-only when accessed through `$this->app->cfg`. A direct read of a missing key throws `\OutOfBoundsException`; `??` and `isset()` check every node on the path and never throw on a missing key. Choose the form by who owns the key:

- citomni/http reads the keys it ships directly, and app cfg such as `locale.charset` and `identity.app_name` with a default. Two reads before dispatch keep a guard for a compiled config from before their key existed; `tests/registry/README.md` lists them. `tests/registry/run.php` checks the property reads in `src/`.
- The app reads keys it sets in its own config files directly, without `??`.
- Other packages, and app code reading a key it does not set, read the keys above with `?? <default>`: they belong to citomni/http, and most exist in HTTP mode only. Example: `(bool)($this->app->cfg->security->captcha_protection ?? true)`.
- Use `isset()` only to branch on whether a node exists.

The app's final configuration is the merged result of the package, providers, and application overlays, not the vendor array alone.

### Environment configuration

Use a common file for portable settings and per-environment overlays for different deployment requirements:

```text
config/citomni_http_cfg.php
config/citomni_http_cfg.dev.php
config/citomni_http_cfg.stage.php
config/citomni_http_cfg.prod.php
```

For production, especially verify the absolute base URL, secure cookie scope, proxy allowlist, non-verbose error pages, cache writability, and protected system operations. Keep actual secrets in appropriate private files or secret facilities, never in tracked config arrays.

### Removed interfaces and configuration names

The current package does **not** provide a registered `$this->app->view` or `$this->app->security` service. Use `tplEngine`, `csrf`, and `captcha` as appropriate.

These older configuration names are not the current contracts:

| Outdated reference | Current home |
|---|---|
| `security.csrf_protection` | `security.csrf.enabled` |
| `security.csrf_field_name` or root `csrf_field_name` | `security.csrf.field_name` |
| `view.view_vars` | `view.vars`, keyed by variable name |
| `webhooks.nonce_dir` | `nonce.dir` |
| `WebhooksAuth::setOptions()` and `assertAuthorized()` | `verify()`, `requireValid()`, `requireOrAbort()` |
| `slugger` of citomni/http and `http.slug` | `slugger` of citomni/infrastructure and `slug` |
| `tags` of citomni/http and `http.tags` | No successor in this package |

The distinction matters when debugging a configuration that appears to be loaded but has no effect. Do not add a compatibility shim merely to preserve outdated documentation examples.

The package no longer registers `slugger` and `tags`, and its baseline no longer has `http.slug` and `http.tags`:

- `slugger` comes from citomni/infrastructure, in HTTP and CLI, with the same public methods. An app that calls it lists `\CitOmni\Infrastructure\Boot\Registry::class` in `config/providers.php` and moves an override of `http.slug` to `slug`, with the renamed keys that the README of citomni/infrastructure lists.
- The tag helpers of `tags` are gone without a successor. citomni/findability registers a `tags` service of its own, for a sitewide taxonomy with its own tables and methods.

---

## Compiled caches and deployment

CitOmni can persist compiled framework maps beneath the application's `var/cache/` directory. In HTTP mode the three important compiled maps are:

```text
var/cache/cfg.http.php
var/cache/services.http.php
var/cache/routes.http.php
```

**`routes.http.php` is part of the HTTP compiled-map set.** It must be considered alongside configuration and service-map caches when preparing a deployment, resetting caches, or diagnosing a stale route.

These are separate from `TemplateEngine`'s compiled template PHP generations and dependency manifests, which also live under the application's cache tree. Do not manually treat individual compiled files as authoritative configuration; the source configuration, providers, and routes remain authoritative inputs.

The HMAC-protected `/_system/reset-cache` and `/_system/warmup-cache` operations can be used by trusted deployment tooling, subject to their actual action contracts. Avoid public or unsigned cache reset hooks.

Rebuild the compiled maps after updating `citomni/http` or a provider, for example with `php bin/citomni cache:warm`. A compiled `cfg.http.php` holds the baseline of the version that built it, and the code reads its own keys directly, so a key that a newer baseline adds is missing until the rebuild.

When a new route or provider registration does not appear, inspect source maps **and** the compiled maps. When a template unexpectedly remains stale, inspect the template cache's writable directory and freshness tracking separately. Neither symptom is fixed by introducing a legacy `view` service.

---

## Performance characteristics

The HTTP layer deliberately avoids expensive work unless a request actually needs it:

- The HTTP service map is lazily resolved and memoized per App.
- Route matching uses explicit maps instead of controller discovery and scan-based routing.
- Request input is a lightweight facade around the PHP SAPI; JSON decoding occurs only on demand.
- Proxy header interpretation is only enabled for configured trusted peers.
- Session reads avoid creating anonymous sessions, while writes start them when needed.
- CSRF verification avoids generating session state on a missing/bad token.
- The nonce ledger uses atomic filesystem claims and bounded opportunistic cleanup.
- Maintenance state is cached within one request and its flag is updated atomically.
- Template compilation reuses fresh, versioned artifacts instead of recompiling every normal request.
- Error logs rotate by size, with explicit retention limits and bounded stack-trace details.
- Existing file responses are streamed rather than materialized as one giant response string.

A hot route still has real costs. Template compilation, image captcha drawing, session persistence, and file/nonce I/O have different cost profiles; profile the actual application workload rather than assuming all requests use every service.

---

## Security and operational boundaries

CitOmni supplies primitives, not an implicit blanket guarantee of authorization. The most important boundaries for an HTTP deployment are:

1. **Controller-owned checks.** A matching POST route is not automatically authorized and does not automatically verify CSRF. Invoke the correct checks in the actual action.
2. **Session transition policy.** Rotate the session ID and CSRF token on relevant privilege changes. Never ignore failed rotation.
3. **Proxy configuration.** Trust forwarded client information only from explicitly allowlisted reverse proxies.
4. **Host and scheme.** Use a canonical HTTPS public-root URL in non-development deployments, especially for cookies and absolute links.
5. **Webhook integrity.** Keep shared HMAC secrets private, sign exact request bytes, and provide a shared writable nonce ledger.
6. **Template safety.** Render untrusted values through escaped expressions. Do not execute templates supplied by end users.
7. **Diagnostic exposure.** Restrict dev instances, unredacted AppInfo, request echo, performance diagnostics, and webhook debugging.
8. **Filesystem permissions.** Make `var/secrets` private, keep sessions/nonces/cache writable only by appropriate processes, and prevent any public web traversal into `var/`.
9. **Uploads.** Validate file content and paths, enforce size limits, and coordinate file writes/deletion with persistence.
10. **Error presentation.** Keep production details off and avoid intentionally injecting secrets into logs or exceptions.

None of these replace domain-level authorization, rate limiting, or database constraints where the application requires them.

---

## Current limitations and explicit design choices

- Route dispatch is explicit; there is no automatic controller scan or application-wide implicit middleware stack.
- CSRF is opt-in per handling action, even though its baseline configuration is enabled.
- Captcha image routing must be registered by the application; challenges depend on `citomni/image` and session state.
- Built-in HMAC verification is an inbound protocol; external senders must implement the same signing convention.
- Sessions are PHP session-backed, not a custom distributed store. Their behavior across workers depends on the chosen PHP session handler and storage.
- The nonce ledger is filesystem-based. Multi-server deployments must share the relevant ledger or provide another compatible replay strategy before relying on cross-node single-use guarantees.
- TemplateEngine compiles trusted CitOmni template syntax; it is not Twig and not a sandbox for arbitrary user-authored code.
- Template compilation still needs file output when warm reuse is disabled.
- Debug and system endpoints are not all governed by one identical authorization policy.

The absence of implicit behavior is deliberate. Integration points should remain visible and testable in the application's controllers and providers.

---

## Troubleshooting

These are the first checks when an HTTP deployment behaves differently from its source configuration:

| Symptom | Check |
|---|---|
| HTTP 500 during boot | Confirm PHP 8.5+, `ext-intl`, Composer dependencies, application root constants, valid locale settings, and writable required directories |
| Site fails to boot in `stage` or `prod` | Set an absolute `http.base_url` or a valid `CITOMNI_PUBLIC_ROOT_URL`; do not rely on development host inference |
| New route returns 404 | Confirm its key is in `config/citomni_http_routes.php` or the correct environment overlay; inspect `$app->routes` and `var/cache/routes.http.php` |
| Valid path returns 405 | Confirm route `methods`; remember the router adds `HEAD` for `GET` and handles `OPTIONS` itself |
| POST returns 413 | Compare declared `CONTENT_LENGTH` with PHP `post_max_size` and upstream web-server limits |
| Form reports CSRF failure | Confirm the form/header field, same browser session, request Origin/Fetch Metadata, HTTPS and proxy configuration, and explicit controller `csrf->verify()` |
| Login loses session or cookie | Check shared `cookie` attributes, `session.cookie_*` overrides, `SameSite=None`/Secure consistency, host/domain/path, session storage, and required ID rotation |
| Captcha image is missing | Register the configured `security.captcha.image_path` route and ensure `captchaImage` from `citomni/image` is available |
| Webhook fails authentication | Check `webhooks.enabled`, the private secret file, its lowercase-hex text key, exact method/path/query/body signature, Unix timestamp, allowed IPs, and writable `nonce.dir` |
| A time on a page is hours off | Times are stored in UTC, and only `$dt()` converts: Check that the template gives it the stored string, not an object without a timezone, that a `_local` column goes through `$dtLocal()`, and that no code shows a time with `\date()`. `/_system/time` tells the timezone of the app |
| Template does not update | Check `view.template_layers`, compiled template artifacts beneath `var/cache`, template dependency freshness, and whether cache warm reuse is enabled |
| Endpoint unexpectedly exposes diagnostics | Audit `/_system/` routes, `?_perf`, `?_viewvars`, and dev-only `?raw=1` AppInfo output; restrict the deployment rather than assuming all system routes are protected |
| `Unknown cfg key` after an update | Rebuild the compiled maps (`php bin/citomni cache:warm` or the signed `/_system/reset-cache`); `var/cache/cfg.http.php` from before the update lacks keys that the new baseline adds |
| Error page looks wrong or logs are absent | Inspect `error_handler.templates`, `error_handler.log.path`, write permissions, and `error_handler.render.detail.level`; don't look for a removed `security` or `view` service |

The HTTP error-handler logs and `X-Request-Id` make it easier to correlate a failing response with the corresponding server-side record. The source maps and current code remain the authority when diagnosing a possible stale compiled artifact.

---

## Testing

The checked-in tests are run through a standalone PHP runner. From the repository root:

```bash
php tests/run.php
```

The [runner](https://github.com/citomni/testing#runner) is in citomni/testing. The environment variable `CITOMNI_TEST_VENDOR` names a directory that holds that package and citomni/kernel as `<vendor>/<name>`, such as the `vendor/` of an app. Without it, `tests/run.php` fails.

The runner invokes the component test suites under `tests/`, including:

```text
tests/captcha/run.php
tests/cookie/run.php
tests/csrf/run.php
tests/datetime/run.php
tests/error-handler/run.php
tests/fetch-metadata/run.php
tests/maintenance/run.php
tests/maintenance-guard/run.php
tests/nonce/run.php
tests/positive-int/run.php
tests/post-max-size/run.php
tests/registry/run.php
tests/request/run.php
tests/request-text/run.php
tests/response/run.php
tests/router/run.php
tests/session/run.php
tests/template-engine/run.php
tests/timezone/run.php
tests/url/run.php
tests/webhooks-auth/run.php
```

The multi-process cases of the nonce and template-engine suites, among them simultaneous template compilation, need `proc_open()` and run only when the environment variable `CITOMNI_TEST_PARALLEL` is `1`; otherwise they count as skipped.

The TemplateEngine benchmark is run by hand, not by the runner:

```bash
php tests/template-engine-benchmark.php
```

It is a diagnostic comparison, not a universal production performance target. The template-engine suite can also compare two engine versions; see `tests/template-engine/README.md`.

The suite includes HTTP server-backed tests and filesystem/locking checks. Run it in a PHP **8.5+** environment with the dependencies and extensions required by the selected tests. Test prerequisites, supported environments, and individual cases are explained in their corresponding `tests/*/README.md` files.

For development syntax checks on Windows CMD:

```cmd
for /r src %f in (*.php) do @php -l "%f"
for /r tests %f in (*.php) do @php -l "%f"
```

In a `.cmd`/`.bat` file, replace `%f` with `%%f`.

---

## Internal structure

The current package layout is organized by its actual responsibilities:

```text
src/
├── Boot/
│   └── Registry.php
├── Controller/
│   ├── CaptchaController.php
│   ├── PublicController.php
│   └── SystemController.php
├── Enum/
│   ├── CsrfFailureReason.php
│   └── WebhooksAuthFailureReason.php
├── Exception/
│   ├── CaptchaConfigException.php
│   ├── CsrfException.php
│   ├── CsrfVerificationException.php
│   ├── IconConfigException.php
│   ├── IconNotFoundException.php
│   ├── NonceConfigException.php
│   ├── NonceException.php
│   ├── WebhooksAuthConfigException.php
│   ├── WebhooksAuthException.php
│   └── WebhooksAuthVerificationException.php
├── Policy/
│   └── FetchMetadataPolicy.php
├── Service/
│   ├── Captcha.php
│   ├── Cookie.php
│   ├── Csrf.php
│   ├── Datetime.php
│   ├── ErrorHandler.php
│   ├── Flash.php
│   ├── Icon.php
│   ├── Maintenance.php
│   ├── Nonce.php
│   ├── Request.php
│   ├── Response.php
│   ├── Router.php
│   ├── Session.php
│   ├── TemplateEngine.php
│   └── WebhooksAuth.php
├── Util/
│   ├── PositiveInt.php
│   ├── RoutePath.php
│   └── Url.php
└── Kernel.php

install/             Application scaffolds and installer manifest
assets/icons/        Package icon definitions
templates/           Vendor public, maintenance and error templates
language/            Translations
tests/               Focused PHP regression and integration scripts
```

The boundaries are intentional:

- `Kernel` owns HTTP-mode bootstrap and lifecycle.
- `Boot/Registry` declares baseline service, configuration, and route maps.
- `Controller/` contains the package's HTTP adapters, not application business workflows.
- `Service/` provides registered App-aware HTTP capabilities.
- `Enum/` and `Exception/` describe stable, explicit failure semantics.
- `Util/` contains pure functions without an App dependency.

There is no Repository layer in this package because it does not own application SQL. Application Operations and Repositories live in the host app or in their relevant domain packages.

---

## Coding and architectural principles

CitOmni HTTP follows the framework's normal discipline:

- PHP 8.5+, Composer, and PSR-4 autoloading.
- PascalCase classes, camelCase methods and variables, and UPPER_SNAKE_CASE constants.
- Tabs for indentation and K&R braces.
- English PHPDoc and inline comments.
- Explicit configuration, predictable failure, and minimal hidden initialization.
- Transport concerns in HTTP controllers; no SQL in services or controllers.
- Prefer a short implementation when extra abstraction brings no concrete value.
- Preserve public API semantics and avoid back-compatibility shims for removed, unsupported services.
- Optimize normal request paths without compromising security and error visibility.

---

## Coding & Documentation Conventions

All CitOmni projects follow the shared conventions documented here:

[CitOmni Coding & Documentation Conventions](https://github.com/citomni/docs/blob/main/contribute/CONVENTIONS.md)

---

## License

**CitOmni HTTP** is open source under the **MIT License**.

See [LICENSE](LICENSE).

The name "CitOmni" and the CitOmni logo are separately protected trademarks of **Lars Grove Mortensen**. The MIT code license does not transfer rights to use the marks as independent branding or imply official affiliation. See [NOTICE](NOTICE).

---

## Trademarks

"CitOmni" and the CitOmni logo are trademarks of **Lars Grove Mortensen**. Factual compatibility references are permitted under the conditions in [NOTICE](NOTICE); do not use the marks as your own product identity or imply sponsorship, endorsement, or certification without permission.

---

## Author

Developed by Lars Grove Mortensen (c) 2012-present.

---

CitOmni - low overhead, high performance, ready for anything.

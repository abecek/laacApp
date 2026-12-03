# Milestone 11 LAAC Extensions

Milestone 11 defines how operators can customize LAAC without maintaining a fork of its source. An extension is a
Composer package that can change application behavior, contribute a feature, or customize the portal. Installing
the package makes it available. **An operator explicitly enables it through a command or the admin panel before
any of its LAAC behavior becomes active.**

This is an implementation plan. The CLI names, manifest, and examples below describe proposed behavior. The first
implementation phase verifies Go! AOP against LAAC before it becomes part of the extension runtime.

## Scope and design decisions

- Use one package format for a site's private customizations and for third-party extensions.
- Provide three core mechanisms. Ordered interceptors change a method call, a preference selects one implementation
  of a supported service or action, and a listener reacts to a business event.
- Use existing feature registries for additive contributions. Multiple payment gateways can coexist. Each has a
  stable key. The active implementation of a single preference is selected explicitly.
- Resolve Blade overrides and frontend assets through the rendering layer. An extension can provide presentation
  alone or combine it with PHP behavior.
- Keep the base installation functional with zero active extensions. Existing bundled integrations, including the
  TFS game driver and Stripe, retain their current configuration and activation rules.
- Publish a small set of supported contracts and view identifiers. Targeting a private method is an advanced
  extension maintained against the installed LAAC version.

The current application already provides several building blocks. The example game driver is a separate Composer
package with a provider. The shop already resolves registered payment gateways and reconciles verified payment
state. The portal has a theme resolver, view fallbacks and URL-based theme previews.
[Game driver development](game-driver-development.md) · [Point payments](stripe-point-payments.md) ·
[Theme system](theme-system.md)

The scope includes two reference scenarios. The auction scenario uses two independent packages to prove that
interceptors compose around an existing private method in LAAC. A third package proves that a new payment gateway
can complete the standard LAAC payment lifecycle. A guild-war example demonstrates how an operator can use the
same mechanisms for a larger custom workflow.

## Package structure

Use the extension's Composer package name as its stable identity. The package can live in Packagist, a private
repository, or a local directory configured as a Composer `path` repository. A provider registers the extension's
services and contributions when LAAC activates the package. Packages own their PHP classes, views, client build,
translations, migrations and tests. Operators manage dependency versions in their installation's Composer manifest
and lock file. [Laravel package development](https://laravel.com/docs/12.x/packages) ·
[Composer repositories](https://getcomposer.org/doc/04-schema.md#repositories-root-only)

LAAC is currently the root Composer project. Keep the installation's extra package requirements and resolved
lock file in its deployment repository or build recipe so they are carried forward when the upstream source is
updated. Preserve extension settings and requested enablement independently of the generated runtime cache. An
upstream application update then changes the release input while activation choices remain the operator's.

```text
my-server/auction-rules/
  composer.json
  src/AuctionRulesServiceProvider.php
  src/CapAuctionDuration.php
  resources/views/
  resources/lang/
  dist/
  database/migrations/
  tests/
```

The extension's provider is declared as data under a LAAC-specific key in Composer metadata. Discovery reads
installed package metadata without constructing providers. Keep the metadata small and version its format. A
package declares its Composer dependency on the supported LAAC version range. Before the first public release,
the reference packages can use the project's current development version constraint.

```json
{
  "name": "my-server/auction-rules",
  "autoload": {
    "psr-4": {"MyServer\\AuctionRules\\": "src/"}
  },
  "extra": {
    "laac": {
      "manifest-version": 1,
      "provider": "MyServer\\AuctionRules\\AuctionRulesServiceProvider"
    }
  }
}
```

The LAAC extension provider stays out of `extra.laravel.providers` and `bootstrap/providers.php`. Otherwise
Laravel could boot it through its own provider discovery before LAAC checks activation. Packages authored for
this lifecycle keep side effects out of Composer autoload files. Package installation remains a trusted deployment
operation under normal Composer rules. Composer scripts and autoload files of separately installed software or its
dependencies can run independently of LAAC's activation switch. A disabled extension is an application state, not
a PHP sandbox. [Laravel package discovery](https://laravel.com/docs/12.x/packages#package-discovery) ·
[Composer file autoloading](https://getcomposer.org/doc/04-schema.md#files)

## Installation and activation

### Operator workflow

1. Install the package through the deployment's normal Composer workflow. Its first visible state is **Installed
   and disabled**. Inclusion in `composer.lock`, package discovery, and a configuration rebuild all preserve that
   state.
2. Inspect the package in the extension list. Show its installed version, declared provider, active state,
   available configuration, and latest activation result. Show any requirements that must be met before enabling it.
3. Use the CLI or the admin panel to request activation. Both invoke the same validation and activation service.
   An admin can activate an already installed package and change installation-level choices. Composer installs
   and upgrades remain deployment operations.
4. Prepare the replacement runtime configuration and make it active through the deployment's supported activation
   procedure. Show **Active** after that configuration is in effect. The panel reports a pending or failed
   activation while the existing configuration continues serving requests.
5. Disable a package with `laac:extensions:disable <package>` or the **Disable** action in the admin panel.
   Both use the same validation and publication service. Remove the Composer package after its active
   configuration and any required pending work have been dealt with. Disabling preserves its settings and data.

The following command names illustrate the interface. `plan` reports the current and proposed configurations,
including matching interceptor targets, effective ordering, preferences, and conflicting view overrides. `enable`
and `disable` use the same plan and publish path as the panel. `status` reports the effective configuration and
any pending change.

```bash
composer require my-server/auction-rules
php artisan laac:extensions:list
php artisan laac:extensions:plan my-server/auction-rules
php artisan laac:extensions:enable my-server/auction-rules
php artisan laac:extensions:status my-server/auction-rules
php artisan laac:extensions:disable my-server/auction-rules
```

### Bootstrap and publication

Separate the installed package inventory, the requested configuration, and the effective configuration used by
running processes. The effective configuration includes the enabled package IDs and versions, approved runtime
settings, selected preferences and view overrides, and references to the generated cache and public assets. Keep
the configuration needed for early PHP bootstrap in the prepared release. PHP-FPM, Artisan, the scheduler, and
queue workers must resolve the same effective configuration for a release.

An extension provider can register services, routes, listeners, jobs or scheduled work only for an effective
configuration in which the extension is enabled. A disabled package remains discoverable as inventory. Its
extension provider, advice, routes, listeners, schedules, Blade overrides and assets stay out of the active
registry, the active route and event caches, and the published page asset list. Package routes and permissions
participate in the normal LAAC middleware and authorization pipeline.

Validate the requested configuration against the installed manifest and the exact code that will run. Prepare
generated interceptors, routes and other Laravel caches, and versioned public assets together. Check the prepared
configuration before publication. Publish it as one deployment unit, then reload PHP-FPM and replace long-running
processes through the supported deployment path. An in-progress request or job uses one configuration for its
lifetime. The operator can inspect which configuration is loaded if a process needs restarting.

For the first supported deployment, serialize activation requests and reuse the documented LAAC deployment
mechanism for cache preparation and process reloads. A permitted admin action can request activation and track its
completion. A deployment process with the required privileges can carry it out. Sites that require a release build
can apply the pending change during that build. The panel must distinguish a recorded request from a live change
and report actionable build errors. [Deployment](deployment.md)

Use the existing admin permission and activity logging conventions. Record the actor, extension ID and version,
requested state, and publication result. Separate view and manage permissions if the panel exposes actions. A
failed preflight or cache build leaves the last working configuration effective. If an update removes a required
target or an enabled package, fail validation before promoting the new release. Recovery can publish the last
working release or an explicitly corrected configuration. [Admin access and activity](admin.md)

### Data and pending operations

Packages with migrations declare their prerequisites. Run required migrations during the authorized deployment
step before making the feature active. Disablement leaves schema and data available, and re-enabling reuses them.
Uninstall and data removal are separate operator actions. Runtime rollback restores the previous configuration
and code when compatible with the database state. A package that changes shared data or schema must document how
its migration affects rollback.

For providers with durable work, identify the work that must finish before disablement. A payment gateway can be
closed to new checkout sessions while it stays active for reconciliation, pending refunds and other outstanding
provider callbacks. Before deactivating it, finish that work or explicitly migrate it to a compatible handler. Apply
the same rule to extension jobs or bridge operations that persist a dependency on the extension's code. A payment
gateway key remains part of the purchase record and continues to identify historical purchases.

## Interceptors, preferences and events

### Intercept an existing method

Use Go! AOP 4 as the candidate engine for method interception. Its trait-based weaving supports methods on
`final` classes and private methods. The proposed LAAC layer generates one thin adapter for each opted-in target
and lets that adapter run LAAC's ordered chain. The normal application source keeps its class names, visibility
and method bodies. Validate the integration on PHP 8.4 with Laravel 12, Composer's optimized autoloader, and the
exact framework or bridge versions selected for the milestone. [Go! AOP Laravel integration](https://aopphp.com/docs/integrations/laravel/) ·
[Go! AOP 4 upgrade and limitations](https://aopphp.com/docs/limitations-upgrading/)

Each declaration supplies a stable ID, target type and method, phase, handler, and order. The first version uses
exact targets. Treat a mandatory declaration as expecting one match. Preflight validates that the target exists
and can be woven, verifies any declared signature expectation, and reports the package and target when validation
fails. Check the generated output or a compile report for required targets so a successful source lookup alone
cannot pass if the loader misses the method. Verify invocation through the normal application entry point.

The operator can override order by stable declaration ID in installation configuration. Sort by increasing order
within a phase. A tie uses a documented stable secondary order, such as the declaration ID, and is reported for
the effective target and phase. A tie is a diagnostic about ordering. Test the order-dependent business result even
when every numeric order differs.

Specify the behavior of the LAAC adapter independently of the semantics of the underlying Go! AOP attributes.
For the first adapter use the following execution model:

- `before` sees the effective arguments, can return validated replacements, and can reject execution with an
  exception. Run multiple handlers in increasing order and pass the current arguments to each handler.
- `around` forms a nested chain with the lowest order on the outside. Its continuation calls the next wrapper
  or the implementation. A wrapper can return directly and skip the remaining inner work. Previously executed
  handlers retain their effects. Keep full method replacements compatible with the target's return type.
- `after` transforms a successful final result, including a replacement result, in reverse order. Define failure
  handling separately. Native Go! AOP `After` has `finally` semantics, so a native aspect and a LAAC result
  interceptor have different execution guarantees. [Go! AOP advice semantics](https://aopphp.com/docs/behaviors/)

In an `around` chain, order 10 runs first on entry and last on return. A cap that must apply to the final result
goes outside a wrapper that adds time. When the inner wrapper uses the continuation, the original method runs
under its own existing application rules. When a wrapper skips it, any validation, persistence, or audit in the
skipped code is also skipped. Treat such a wrapper as an intentional replacement by a trusted package. Ordinary
rules and listeners should avoid external side effects inside retried transactions.

The reference packages can both target `FreezeHouseAuctionTerms::getDurationSeconds()`. It is private on a
`final readonly` class and is reached by the existing `freeze()` action. One wrapper adds six hours and the other
caps the result at 48 hours. Given a 48-hour default, placing the cap outside the extension yields 48 hours.
Reversing the wrapper order yields 54 hours. The integration test configures its own isolated auction settings.
[Auction terms](houses.md)

```php
// Proposed registration API inside the active package provider.
$extensions->around(
    id: 'my-server/auction-rules.cap-duration',
    target: FreezeHouseAuctionTerms::class . '::getDurationSeconds',
    handler: CapAuctionDuration::class,
    order: 20,
    expectMatches: 1,
);
```

Keep `final` where appropriate. Method weaving and selection between implementations of an interface do not require
subclassing the core implementation. Opening a concrete class for inheritance is a separate compatibility decision.
Avoid expanding protected internals solely to make existing classes replaceable.

### Select a preference

Expose preferences for selected service or application contracts with a documented default. Operators choose one
implementation for a contract. Where a package decorates the default, it can inject that implementation explicitly
and delegate. LAAC resolves a single effective selection and reports competing required selections during plan
validation. An interceptor targeting a concrete method still depends on that method being executed. If a preference
selects an implementation that does not delegate to it, interceptors targeting the original method are outside
that execution path. Document the effective selection alongside the matching interceptor targets.

For guild wars, a simple customization can reject a declaration before the standard operation records it. A larger
custom workflow can collect votes and negotiate terms in its own package, then use a supported application entry
point for an approved declaration. If the milestone exposes a preference for this flow, switch the server entry
point and the chosen UI consistently so standard declaration actions cannot bypass a required approval. Keep the
existing authority checks, journal and TFS publication path available to the default implementation and its
delegating extensions. [Guild wars](guild-wars.md) · [Laravel container](https://laravel.com/docs/12.x/container)

### React to confirmed events

Use typed Laravel events for reactions such as sending a notification or synchronizing a CRM. Give each supported
event a defined business meaning and a small documented payload. Where a reaction needs a committed local change,
dispatch after commit. For TFS operations, distinguish the request, source confirmation, and publication in LAAC.
Listeners that send messages or perform external writes should tolerate repeat delivery and use a stable event or
operation identifier when needed. [Laravel events](https://laravel.com/docs/12.x/events#dispatching-events-after-database-transactions) ·
[Game bridge](game-bridge-communication.md)

### Register additive providers

Use the existing domain registry when several implementations should coexist. A new point-payment package registers
a `PointPaymentGateway` under its own key, handles authenticated provider notifications, and asks LAAC to reconcile
the verified purchase through a supported entry point. Checkout availability and background reconciliation are
distinct capabilities. The core retains payment identity checks, crediting, reversals and the point ledger. Add the
missing generic integration where the current webhook and scheduled reconciliation are Stripe-specific. The
reference gateway can use a test provider and should exercise duplicate notifications, mismatched amounts or
currency, reconciliation after a missed notification and closing new checkout while pending payments finish.
[Item shop](item-shop.md) · [Stripe point payments](stripe-point-payments.md)

## Blade, CSS, JavaScript and other assets

### Blade views and slots

Packages can **add content to a named slot** or **replace a supported Blade view**. Render contributions to a
multi-contributor slot in the configured order. For an exclusive override, resolve the selected provider for the
active theme first, then the selected common override, the active theme's built-in view, and the configured fallback
theme. Competing overrides at the same scope need one explicit operator selection. The effective theme comes from
the current request, including a valid URL-based theme preview.

Document view identifiers and expected inputs for supported layouts, pages, partials and selected component views.
Route targeted Livewire views through the resolver as they are exposed. A replacement Blade keeps the existing
component's public state and action contract. A new form workflow can register its own component instead. Existing
theme resolution, localized navigation and preview behavior provide the starting points for integration.
[Theme system](theme-system.md)

### CSS and static assets

Packages can supply additional classes or override supported tokens and selectors in their own CSS. Resolve
assets by public portal or admin scope, effective theme and page. For the portal, load core and theme CSS first,
then ordered extension styles, then operator-wide overrides, then operator overrides for the active theme. CSS
specificity, cascade layers and importance still apply. Use stable semantic tokens and namespaced classes for
extension-owned elements. Common overrides apply to all public themes. A theme-specific asset applies when that
theme is resolved from the default setting or from the URL.

Package authors can build their JS and CSS in their own repository. The deployment publishes their prebuilt,
versioned scripts, styles, images, fonts and other files under a package-specific public path. Integrate with
normal asset URLs and the existing content security policy. The core Vite build keeps its current entry points.
Clear retired published assets only when no live release uses them. [Laravel package assets](https://laravel.com/docs/12.x/packages#public-assets) ·
[Content security policy](csp.md)

The operator can provide the first rule in a common stylesheet and the second in a Harbor override. The example
changes an existing LAAC token and adds a package class for use in its own Blade view.

```css
/* Common override */
:root[data-public-theme] {
    --laac-accent: #926b2e;
}

/* Harbor override */
:root[data-public-theme="harbor"] {
    --laac-accent: #24727c;
}

.war-tools__summary {
    border-left: 3px solid var(--laac-accent);
}
```

### JavaScript components

Support additive modules first. They can mount their own widget or subscribe to documented browser and Livewire
events. Load them only in their declared scope and initialize them at the relevant page or component lifecycle.
Modules that attach listeners or observers should clean up when their component is removed. Use idempotent mounting
where navigation can revisit the same component. [Livewire JavaScript](https://livewire.laravel.com/docs/4.x/javascript)

Expose named JavaScript component factories where a real customization needs to change an existing client-side
behavior. Operators select one replacement factory for the target. Ordered decorators can then wrap that factory.
Resolve the result before the component initializes. Scope registration and selection to the portal or admin, page,
and active theme as applicable. Avoid making a component override depend on which unrelated bundle runs last.

An initial example can expose the `boundedItemList` factory used by the public house bids view. A decorator can
request two more visible items while retaining the existing height calculations and observer cleanup. A replacement
can provide a different list implementation that preserves the view's expected public interface. Either change works
on the existing view when it fulfills the published factory contract.

```javascript
// Proposed API in an extension module.
laac.ui.decorate('house-bids.list', { order: 20 }, (next) => (visible) => {
    return next(visible + 2);
});
```

## Compatibility, upgrades and diagnostics

- Version the extension manifest and the supported APIs. Treat Composer’s LAAC version constraint as a first
  compatibility check. Prefer extending a documented event, registry, contract, view, or JS factory when it covers
  the customization.
- Treat a hook targeting an internal method as tied to implementation details. The operator or package maintainer
  owns its compatibility tests when LAAC changes. A signature check detects structural changes. A behavior test
  is needed even when the class and method names stay the same.
- Show effective and pending configurations in CLI and admin diagnostics. Include target, phase, plugin ID, order,
  selected preference and view override, and the version that built the runtime cache. Display missing targets,
  ties and incompatible selections against the package that declared them.
- Build the candidate release without serving it. Run the package tests and normal LAAC smoke tests with the
  prepared caches before publishing. Restart long-running processes with the effective configuration. Validate
  changes against isolated application and game fixtures. [Testing guidance](quality.md) · [Deployment](deployment.md)
- A local, version-pinned patch remains an option for changes beyond the extension mechanisms. Its owner is
  responsible for applying and verifying it against future LAAC releases.

### Test the base application and the customized installation

Run the normal LAAC PHPUnit suites with extensions disabled to verify the default behavior. Then test the
installation with the same enabled extensions, versions, preferences and interceptor order as the candidate
release. Run the enabled packages' tests together with applicable core tests against isolated fixtures. A unit
test that constructs a core class directly can verify the default implementation. A custom behavior test should
also exercise the real entry point with the extension active and the prepared runtime cache. For example, the
base auction fixture can assert 48 hours while the installation test asserts 54 hours with both wrappers in the
chosen order. [Existing test suites and isolation guidance](quality.md)

A package can propose replacement tests for expectations it deliberately changes. Apply replacements only in
the customized installation's test run, after explicit approval in operator-owned test configuration. Record the
exact core test or data set, the responsible extension or combination of extensions, the reason, and the tests
that verify the installation's expected behavior. Installing or enabling a package alone grants no permission
to exclude a test. Keep invariant coverage for authorization, duplicate settlement, rollback and related safety
properties. If an affected test checks both an installation-specific default and an invariant, retain the invariant
in the replacement coverage.

Report which base expectations were excluded in the customized run and which replacement tests ran. An
expected change counts as verified only when its replacement tests pass. Treat a stale test selector, a missing
replacement, or a failing replacement as an error in the customized test run. Keep both test runs in CI or an
equivalent release verification environment. Production activation uses the tested release configuration and the
normal activation checks.

## Implementation sequence

1. **Verify the method interception engine.** Pin the framework and evaluate the bridge against the current
   Laravel and PHP versions. Intercept `FreezeHouseAuctionTerms::getDurationSeconds()` from two independent
   test packages. Verify HTTP and queue execution, optimized Composer autoload, generated code and the deployed
   cache. Benchmark the same representative request with AOP off, with AOP enabled and no advice, and with
   advice active. Track first request after a restart separately from steady state. Use the result as the decision
   point for adopting the engine. [Go! AOP benchmark methodology](https://aopphp.com/docs/production/#how-the-numbers-were-measured)
2. **Deliver package discovery and activation.** Implement manifest validation, effective configuration and
   activation status, CLI commands, admin permissions and auditing, and the preparation and publication path.
   Verify installed-but-disabled behavior before adding package examples with runtime side effects.
3. **Deliver the core mechanisms.** Wire interceptor ordering, generated adapters and diagnostics. Add preference
   selection for the first supported contract and a documented event example. Complete the generic payment
   reconciliation entry for the reference gateway. Keep the initial set of published contracts small.
4. **Deliver presentation support.** Extend the view resolver and public layout once, add package asset
   publication and theme-aware selection, and expose an initial slot and a named JS component factory.
5. **Ship the reference packages and guides.** Run the same documented install, enable, disable and upgrade
   workflow that operators will use. Verify the base test suites and demonstrate an operator-approved
   replacement test in the customized installation before closing the milestone.

## Acceptance checks

- [ ] Installing or updating a disabled package does not boot its provider, run advice or listeners, expose routes,
  add scheduled work, alter views, or load its assets. Composer discovery and cache rebuilds preserve that state.
- [ ] Enable and disable an extension from the CLI, then repeat both operations from the admin panel. Both surfaces
  use the same validation and publication path, apply the authorization rules for their contexts, and report the
  same effective state. Concurrent requests are serialized. Failed validation or warm-up leaves the last working
  release active.
- [ ] Two packages intercept the same existing private method on a `final readonly` class. Their effective order
  and tie diagnostics are visible. An order override changes the expected result. One `around` can suppress the
  inner call, and a successful result is processed according to the documented `after` semantics.
- [ ] Required missing or unsupported targets fail preparation of the candidate release. A valid target executes
  from the normal entry point with a fresh and warmed deployment cache. PHP-FPM, Artisan and workers use the
  expected enabled set. Disabled advice is absent after the runtime change takes effect.
- [ ] A preference can delegate to the core default. Competing selections require an explicit choice. An event
  after a committed action reaches a queued listener, while rollback leaves no success event for that action.
- [ ] A second payment gateway coexists with Stripe. Verified notifications and retries reconcile through the core
  ledger without duplicate credit. Closing checkout for the gateway still allows pending payments to finish.
- [ ] Common and per-theme Blade, CSS and JS resolve correctly for the default theme and a theme selected in the
  URL. Competing exclusive overrides are visible. Multiple slot contributions and JS decorators compose in order.
- [ ] Disabling an extension removes its active contributions and preserves data. A failed upgrade or a rollback
  has a documented recovery path that accounts for outstanding extension work and migrations.
- [ ] A test of default behavior passes with extensions disabled. The corresponding customized test passes with
  the intended active packages. The customized run reports the explicitly approved replacement and rejects a
  missing or failing replacement test. The baseline suite retains the original test.
- [ ] Install the packages for both reference scenarios, enable them, deploy a compatible LAAC update, and finish a workflow started
  before the update. Verify behavior through regular UI and background entry points on isolated data.

## Documentation and wiki examples

Publish an operator guide and an author guide alongside the implementation. The guides should match shipped
commands and contracts. Keep examples small enough to create locally and runnable against the reference packages.

| Guide | Example and verification |
| --- | --- |
| Install and activate | Install a local Composer package, see it listed as disabled, enable it from CLI or admin, check the effective configuration, then disable it. |
| Change an existing method | Add a `before` rule or an `around` wrapper on a private method. Inspect the generated order and see how a missing target is reported. |
| Compose two packages | Use the auction duration examples, reverse the order from operator configuration, and verify both outcomes through the normal application action. |
| Replace a service or process | Select a preference with the default implementation available for delegation. Explain when to own a separate workflow and publish an approved intent back to LAAC. |
| React to a result | Subscribe to a business event, explain when it is committed or confirmed, and make the external effect safe to retry. |
| Add a payment gateway | Start checkout, receive a verified callback, reconcile the purchase, and close the method to new purchases while old ones finish. |
| Customize the portal | Add a slot, override a Blade view, change a CSS token globally and per theme, and add or replace a named JS behavior. Check the result using both default and URL-selected themes. |
| Test a deliberate behavior change | Run the default suite, approve a replacement for one changed expectation in the customized run, and verify that the replacement preserves applicable invariants. |
| Upgrade and troubleshoot | Keep the installation's package list and lock file, inspect diagnostics, rerun reference tests, verify warmed caches, and recover the last working configuration. |

Every recipe should state what it depends on, which parts LAAC supports as stable, and the smallest test that
confirms it still works after an upgrade. Review the roadmap, architecture, deployment and affected feature guides
against the implementation before marking the milestone complete.

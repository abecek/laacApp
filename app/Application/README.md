# Application Layer

The application layer contains use cases, actions, DTOs, and application services. It coordinates domain behavior and infrastructure contracts without putting business workflows in UI, controllers, Eloquent models, or Blade views.

Application services may depend on domain contracts and infrastructure interfaces, but they should keep framework coupling explicit and minimal.

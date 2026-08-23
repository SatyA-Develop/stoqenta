# Category configuration system

Business categories are platform data, not frontend constants. The backend publishes enabled configuration; web and mobile render the same definitions.

## Data model

- `business_categories`: identity, display name, description, enabled state, and ordering.
- `business_subcategories`: optional narrower classification.
- `category_fields`: key, label, data type, required/repeatable flags, validation JSON, UI JSON, and ordering.
- `category_features`: feature key, enabled state, and configuration JSON.
- `category_images`: purpose, asset URL/path, alt text, and locale.
- `category_settings`: typed configuration values and onboarding/analytics metadata.

Stable machine keys are immutable after use. Labels are localizable. Disabling configuration hides it from new selection but does not invalidate existing businesses.

## API contract

Public registration can read enabled category summaries. Authenticated users can read the full configuration for their organization's chosen category. Only platform administrators can mutate configuration. API responses include a configuration version/ETag so clients can cache safely.

## Field rendering and validation

Supported initial field types are text, textarea, integer, decimal, boolean, date, select, multiselect, and reference. Each field definition has server-side validation rules; UI hints are presentation only. Product category values will be validated against the server definition and stored in normalized core columns where queried heavily, with sparse category-specific data stored separately.

## Category-aware experience

One shared design system changes enabled modules, fields, terminology, onboarding, dashboard cards, examples, empty states, and imagery. It does not fork the application. The initial seed includes the requested 28 category choices; detailed field/feature presets arrive with their category modules after the product schema exists.

## Governance

Configuration changes are audited. Destructive key/type changes are blocked when data exists and require a versioned migration. Asset entries require accessible alt text and must reference approved/licensed media. Regulatory features are configurable capabilities, not claims of compliance.

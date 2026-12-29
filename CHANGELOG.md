# Changelog

## Unreleased

- `KnownConstructionNormalizer`: value objects are normalized without looking up a plan first, which they never have. With a `plan_cache_pool`, this saves one cache lookup per value object class and request.
- `KnownConstructionNormalizer`: the denormalization has less overhead per constructor parameter, and nested value objects are normalized with fewer calls.
- `KnownConstructionNormalizer`: an `UnsupportedException` thrown by the constructor of a nested class for a nullable parameter leads to the same exception as with the `PropertyNormalizer`.

## 2.0.3

- Fixed a regression of 2.0.2 for doctrine types registered with a `*NormalizableThroughLookupType` class by other packages (e.g. `buron-digital/date-time-precision`) or the app (`types` in the `doctrine.yaml`) instead of the automatic registration. With `doctrine/doctrine-bundle` 3.4, `doctrine/dbal` 4.6 and `doctrine/orm` 3.8 (or without the ORM), the type services of the bundle gave each connection a type provider with instances of its own for those types, which didn't know their class and failed on every conversion (e.g. hydration or `doctrine:schema:update`) with `TypeNotRegistered: Type of the class …ThroughLookupType@… is not registered.`
  - The bundle registers every lookup type of the type configuration whose name is a class as a service with its class as well, not only the ones of the `implementation_directories`. Types tagged by the app (e.g. with `#[AsDbalType]`) still take precedence.
  - The compiler pass of the bundle runs with the priority -5 (type "before optimization"): after the compiler passes of other bundles with the default priority, which add their types to the type configuration, and before the DoctrineBundle registers the types (priority -10).

## 2.0.2

- The doctrine types of the automatic registration (`*NormalizableThroughLookupType`) no longer depend on finding their own instance in the global type registry of `doctrine/dbal` to know the class they convert. With `doctrine/doctrine-bundle` 3.4, `doctrine/dbal` 4.6 and `doctrine/orm` 3.8 (or without the ORM), the types are resolved through the type provider of the connection, and a reboot of the kernel (e.g. in tests) replaces the instances in the global type registry. A type instance of the previous container then failed with `TypeNotRegistered: Type of the class …ThroughLookupType@… is not registered.`
  - The types take the class they convert as an optional constructor argument (`new StringNormalizableThroughLookupType(UserName::class)`). With it, the class isn't looked up anymore, so the deprecated `Type::lookupName()` isn't called.
  - From `doctrine/doctrine-bundle` 3.4 on, the bundle registers each type as a service with its class as well (tagged with `doctrine.dbal.type`). The DoctrineBundle uses these instances for the connections. Types already tagged by the app (e.g. with `#[AsDbalType]`) or configured in the `doctrine.yaml` take precedence as before.
  - The types are still registered through the type configuration of the DoctrineBundle, so they stay available in the global type registry for code using `Type::getType()`. Those instances and types created without the class still look up their class through their name in the global type registry (deprecated since `doctrine/dbal` 4.6).
- Removed the deprecated abstract doctrine type `StringEnumType`. It was announced to be removed in 2.0.0, but its removal was forgotten (in 2.0.0 and 2.0.1) and is made up for with this release. See the [upgrade guide](./UPGRADE.md#removed-the-stringenumtype) for how to switch to the automatic doctrine types.

## 2.0.1

- Removed the deprecated abstract doctrine types (`StringNormalizableType`, `IntNormalizableType`, `FloatNormalizableType`, `BoolNormalizableType` and `ArrayNormalizableType`). They were announced to be removed in 2.0.0, but their removal was forgotten and is made up for with this release. See the [upgrade guide](./UPGRADE.md#removed-the-abstract-doctrine-types) for how to switch to the automatic doctrine types.
- `KnownConstructionNormalizer`: classes implementing `\Traversable` (e.g. through `\IteratorAggregate`) are normalized like by the serializer without it again: element by element (as a list, or an empty object for an empty `\Countable` with `preserve_empty_objects`), directly as well as nested in other classes. The plan normalized them as an object of their properties. They are still denormalized through their plan (diagnosed as `TRAVERSABLE`, by design). Plans cached by 2.0.0 aren't reused.
- `KnownConstructionNormalizer`: classes with a private property of a parent class are left to the `PropertyNormalizer`, which normalizes and denormalizes that property as well (diagnosed as `PROPERTY_IS_INHERITED`). The plan left it out.
- `KnownConstructionNormalizer`: classes without properties (e.g. events without payload) are diagnosed as `NO_PROPERTIES` (by design, the `PropertyNormalizer` doesn't support them) instead of `PARAMETERS_DIFFER_FROM_PROPERTIES` with "parameters: [], properties: []". They still get no plan.
- `KnownConstructionNormalizer`: parameters with the literal types `true` and `false` (also nullable) are handled by the plan instead of leaving their classes to the `PropertyNormalizer` as `UNSUPPORTED_TYPE`. Like for the `PropertyNormalizer`, only exactly the bool of the type is accepted, any other value falls back to it.

## 2.0.0

- **[Breaking change](./UPGRADE.md#renamed-package-and-namespace)**: Renamed the package from `digital-craftsman/self-aware-normalizers` to `buron-digital/self-aware-normalizers` and the namespace from `DigitalCraftsman\SelfAwareNormalizers` to `BuronDigital\SelfAwareNormalizers`. Apart from the names, nothing changed.

## 1.5.1

- The doctrine types of the automatic registration (`*NormalizableThroughLookupType`) look up the class name only once per type instance instead of for every value converted to PHP. The lookup (`Type::lookupName()`) is deprecated since `doctrine/dbal` 4.6 and triggers a deprecation on every call, which is expensive when deprecations are triggered (e.g. `DOCTRINE_DEPRECATIONS=trigger`). With `doctrine/dbal` 4.6, the deprecation is still triggered once for every type instance that converts a value or builds an SQL declaration.

## 1.5.0

- Added the optional `KnownConstructionNormalizer` (`self_aware_normalizers.known_construction_normalizer`, disabled by default): a fast path in front of the `PropertyNormalizer` for plain constructor-promoted classes and self-aware value objects, with exactly the same results. It precomputes a plan per class and is about 8× faster for the normalization and 12× faster for the denormalization of large object graphs (see the README for the setup of the measurement).
- Anything the plan doesn't handle exactly like the `PropertyNormalizer` falls back to it, so a class that misses the fast path only costs performance:
  - Context options are an allowlist; options of your own can be accepted through `accepted_context_keys`.
  - The fallback must be exactly the `PropertyNormalizer` without serializer mapping, with every other constructor argument in its default value (validated when the container is built).
  - Classes a normalizer in front of the `KnownConstructionNormalizer` may handle are never handled inline; normalizers that never handle them can be declared in `neutral_normalizers`.
  - Collections that `symfony/serializer` 8.2 handles differently than 8.1 (arrays that aren't lists for lists, elements of union types) go to the fallback.
- Union types: values of native and PHPDoc unions (also `list<A|B>` and collections of interfaces) are normalized by their runtime class. For the denormalization, unions of scalars are handled by the plan, a set value of a union with other members goes to the fallback.
- Plans can be cached across requests in a PSR-6 pool (`plan_cache_pool`), under the build id of the container.
- Added the profiler panel "Self-Aware Normalizers" (menu entry "Self-Aware Norm."): the classes of a request that took or missed the fast path and why, the values sent through the serializer, the plans built or loaded, the configuration and the serializer mapping that is ignored.
- Documented the cache of the type extractor for production.
- CI runs the tests against the next version of Symfony as well.

## 1.4.0

- Added support for PHP 8.6.
- Dropped support for PHP 8.4.

## 1.3.0

- Added new doctrine types that are registered automatically depending on the interface.
- Deprecated previous doctrine types. They should be replaced with the automatic registration.
- Fixed deprecation for JSONB type.

## 1.2.1

- Fixed length handling for `StringNormalizableType` and `StringEnumType`.

## 1.2.0

- Added support for PHP 8.5.
- Dropped support for PHP 8.3.
- Added support for Symfony ^8.0.
- Dropped support for Symfony 7.3 and below. Only the 7.4 LTS version is still supported.

## 1.1.0

- Added `denormalizeWhenNotNull` through interfaces and traits.

## 1.0.0

- Added configuration to automatically register all custom doctrine types in one or multiple directories.

## 0.3.0

- Fully support PHP 8.4.

## 0.2.0

- When scalar values (`string`, `int`, `float` or `bool`) are provided to a doctrine type, then they are piped through without trying to normalize them.

## 0.1.0

- Initial release

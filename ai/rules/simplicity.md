# Simplicity and abstraction

Priority when rules conflict: **1. Simplicity → 2. Consistency with existing code → 3. Architecture purity.**
When unsure, choose the simpler solution, fewer classes, fewer files. Keep logic close to where it is used.
Exception: every service, repository and entity has an interface, even with a single implementation
(`architecture.md`). The rule of 3 does not apply to these interfaces.

## Abstraction

- Rule of 3: 1× inline, 2× notice the pattern, 3× abstract. Small duplication beats a generic abstraction.
- Apart from the interfaces above, no new interface, factory, strategy or helper "for later". The existing ones
  (`RequestValidatorFactory`, `AuthStrategyFactory`) exist because there are several implementations or a test seam;
  add a new one only for the same reason.
- No new Composer package without asking.
- Do not add config, feature flags, fallbacks or error handling for cases that cannot happen.

## Scope of a change

- Change only what the task needs. No drive-by renames, reformatting or cleanup of untouched code.
- Do not rename existing public methods, columns or routes unless asked (the frontend depends on them).
- A refactoring must reduce complexity; delete a useless abstraction instead of moving it.

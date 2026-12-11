---
name: farsify
description: Persian RTL React motion/UI patterns from Farsify (88 copy-own components). Use when building Persian/RTL interactive UI, motion-heavy inputs/buttons/nav, or when the user asks for Farsify-style components. Prefer adapting patterns into this panel's PHP/CSS stack unless the task is already React.
---

# Farsify

Upstream: https://github.com/mmdju/farsify · Live: https://farsifyui.ir

Farsify is a **copy-into-project** catalog (not an npm runtime dependency). Each component ships source + optional CSS. License: FCL 1.0 — read upstream `LICENSE.md` before commercial reuse of copied files.

## When to use

- Persian / RTL product UI that needs polished micro-interactions
- Inputs, commit/hold buttons, gooey nav, loaders, showcase cards
- Inspiration when existing Learn Max CSS feels flat

## How to apply in Learn Max

1. Prefer **porting the interaction idea** into existing PHP templates + CSS (edu/accounting panels), not standing up a parallel React app.
2. Keep RTL: logical properties (`margin-inline`, `inset-inline`), `dir="rtl"`, isolate LTR snippets with `<bdi dir="ltr">`.
3. Animate `transform` / `opacity` only; respect `@media (hover: hover) and (pointer: fine)` for hover motion.
4. Match Learn Max brand tokens when porting (do not import Farsify demo colors wholesale into accounting/edu chrome).
5. If a full React island is justified, copy only the needed component folder from upstream and own the file in-repo.

## Catalog (IDs)

### Inputs (19)
`code-slots`, `comet-dial`, `day-picker`, `elastic-slider`, `favicon-search`, `input-switch`, `jelly-radio`, `otp`, `peek-rating`, `pinned-list`, `scrub-field`, `set-timer`, `spring-check`, `squish-switch`, `stepper`, `task-list`, `theme-selector`, `voice-note`, `wake-slider`

### Buttons / actions (15)
`bell-toggle`, `countdown-delete`, `delete-button`, `fuse-button`, `hold-button`, `magnet`, `notification-bell`, `pulse-heart`, `save-button`, `slide-commit`, `sling-button`, `slingshot`, `specular-button`, `swipe-row`, `voice-pill`

### Navigation (15)
`bottom-menu`, `bounce-sidebar`, `branched-menu`, `carousel`, `discrete-tabs`, `file-tree`, `filter-menu`, `flower-menu`, `glide-select`, `gooey-nav`, `gooey-navbar`, `hook-sidebar`, `pop-menu`, `rail-toc`, `rubber-segment`

### Loaders & status (6)
`lattice-loader`, `refine-frame`, `scan-document`, `status-mark`, `thought-line`, `toast-stack`

### Showcase (33)
See upstream `components/README.md` for the full showcase list (`tilted-card`, `paper-crumple`, `circular-gallery`, `card-swap`, …).

## Workflow

1. Identify the closest Farsify ID for the request.
2. Fetch/read upstream component README + source for that ID (clone or browse github.com/mmdju/farsify/tree/main/components/<id>).
3. Port the minimal behavior into the target surface.
4. Verify RTL, keyboard focus, reduced-motion, and mobile tap targets.

---
name: ghazal-ui
description: Mandatory design spec for the Learn Max / Ghazal educational and accounting panels. You MUST read and follow this skill before any UI, CSS, layout, modal, sheet, button, sidebar, form, color, animation, or visual change.
---

# Learn Max UI — gate skill

This is the design spec for panel UI work. Not a suggestion.

Upstream motion taste: https://github.com/emilkowalski/skills  
Local copies: `.cursor/skills/` (and legacy `panel-ops/skills/emilkowalski/`)

Do **not** reply with upstream skills' “I'm ready…” greeting. Read the specs, then implement.

## First action

Read these with the Read tool before touching UI code:

1. `.cursor/skills/emil-design-eng/SKILL.md`
2. `.cursor/skills/animate/SKILL.md`

Then, if it applies:

| Situation | Read |
| --- | --- |
| Modal, sheet, press, spacing, translucency | `.cursor/skills/apple-design/SKILL.md` |
| Building the motion (button, toast, drawer, stagger) | `.cursor/skills/animate/RECIPES.md` |
| Phone / tap highlight / 100vh / input zoom | `.cursor/skills/mobile-native/SKILL.md` |
| Long names, empty lists, overflow | `.cursor/skills/break-ui/SKILL.md` |
| Reviewing motion you wrote | `.cursor/skills/review-animations/SKILL.md` |
| Killing generic AI look | `.cursor/skills/antislop/SKILL.md` |
| Persian RTL product details | `.cursor/skills/kashi-design/SKILL.md` or `.cursor/skills/farsify/SKILL.md` |
| Modern platform APIs | `.cursor/skills/modern-web-guidance/SKILL.md` |

## Tokens (copy, do not invent)

```css
--ease-out: cubic-bezier(0.23, 1, 0.32, 1);
--ease-in-out: cubic-bezier(0.77, 0, 0.175, 1);
--ease-drawer: cubic-bezier(0.32, 0.72, 0, 1);
```

Press: `transform: scale(0.97)` on `:active`, 100–160ms.  
Enter: `scale(0.95)` + `opacity: 0`, never `scale(0)`.  
Hover motion: only inside `@media (hover: hover) and (pointer: fine)`.  
Inputs: 16px minimum. App height: `100dvh`. Animate `transform` and `opacity` only.

## This codebase

- PHP + CSS. Cheapest tool that works. Do not add Framer Motion for a fade.
- RTL. Test the actual panel, not a LTR mock.
- Accounting Learn Max brand: blue `#1938B8`, teal `#51B5B2`, black — do not invent a purple gradient theme.
- English liquid-glass stays unless the user asked to change it. German UI is `.german-app` / `html.german-html`.
- After UI changes, verify in the browser or live page. A screenshot of a static state is not verification.

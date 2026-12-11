---
name: learnmax-skill-pack
description: Index of installed agent skills for Learn Max. Use when unsure which UI/design/web skill to load, or when the user asks what skills are available.
---

# Learn Max skill pack

Installed under `.cursor/skills/` from these upstreams:

| Source | Skills | Use for |
| --- | --- | --- |
| [emilkowalski/skills](https://github.com/emilkowalski/skills) | `emil-design-eng`, `animate`, `review-animations`, `mobile-native`, `break-ui`, `apple-design`, … | Motion taste, UI polish |
| [miqdadbadjuber/anti-slop](https://github.com/miqdadbadjuber/anti-slop) | `antislop`, `antislop-ui`, `antislop-copywriting`, … | Kill AI-slop UI/copy |
| [omid-io/vibe-ui-suite](https://github.com/omid-io/vibe-ui-suite) | `ui-kit`, `ui-verifier`, `visual-chemistry-engine`, … | Component recipes + verification |
| [GoogleChrome/modern-web-guidance](https://github.com/GoogleChrome/modern-web-guidance) | `modern-web-guidance`, `chrome-extensions` | Modern web platform APIs |
| [Sepantapouya/Kashi](https://github.com/Sepantapouya/Kashi) | `kashi-design`, `kashi-new-component` | Persian RTL design system rules |
| [mmdju/farsify](https://github.com/mmdju/farsify) | `farsify` | Persian motion component patterns |
| Learn Max | `ghazal-ui` | Mandatory panel UI gate for edu/accounting |

## Suggested order for UI work

1. `ghazal-ui` (panel constraints)
2. `modern-web-guidance` (native platform patterns via CLI search)
3. `antislop` / `antislop-ui` (anti-generic look)
4. `emil-design-eng` or `animate` (motion)
5. `kashi-design` or `farsify` when the surface is Persian/RTL-specific
6. `ui-kit` when you need a component recipe catalog

Do not dump every skill into context. Load only what the task needs.

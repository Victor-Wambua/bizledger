# Responsive design

Two genuinely different layouts, not a squeezed desktop.

| Breakpoint | Layout |
|---|---|
| ≥1024 | Sidebar + sticky top bar; two-pane reconcile; 3-column home; tables |
| 768–1023 | No sidebar; top bar; single-column cards; tables scroll inside wrappers |
| <768 | App bar + **bottom tab bar** with raised **Capture** button; single column; tables become **cards** (description + amount, meta line beneath); reconcile list→detail full-screen; capture and "More" as **bottom sheets**; detail drawer full-width |

Mobile-first priorities (shop owner, Android): capture receipt, cash figure first, approve matches in two taps, 44-px+ targets, no hover dependence, number keyboards (`inputmode=decimal/numeric`), thumb-zone actions at bottom, swipe on categorise with button equivalents.
Desktop priorities (accountant): density, keyboard shortcuts, side-by-side evidence, bulk filters, exports.
Performance intent: no web fonts, no CDN, inline SVG, ~110 KB of JS/CSS in the prototype. Low-data friendly (statements processed locally in the prototype).
Verified at 1440×900 and 390×844 (screenshots in `screenshots/`, light and dark); tablet width was not separately screenshotted (see design-review.md).

# Accessibility (target WCAG 2.2 AA)

## Measured contrast (real computations)
`tools/contrast.mjs` computes WCAG 2.x relative-luminance ratios. Results: `screenshots/contrast-results.json`.
- **Token pairs:** 42 pairs (21 light + 21 dark) — text pairs ≥4.5:1, non-text (focus ring, control borders, chart marks, rule) ≥3:1. **0 failures after one fix** (control borders `line-strong` initially measured 2.18 light / 2.11 dark and were darkened to 4.14 / 4.13).
- Key values (light/dark): ink on paper 13.88 / 15.36; secondary text on paper 6.58 / 8.58; on-brand on brand 7.84 / 7.95; ok on ok-soft 5.57 / 7.03; warn on warn-soft 6.36 / 7.79; bad on bad-soft 5.29 / 7.12; info on info-soft 5.92 / 7.02; focus ring on surface 6.70 / 7.62; chart-out on surface 4.84 / 7.20.
- **Rendered DOM sampling:** 3,134 text elements across 11 screens × desktop/mobile × light/dark; computed colour vs effective background (alpha composited); 0 below 4.5:1 (3:1 for large text). This is a sampling script, not a full audit tool.

## Implemented patterns
Skip link; landmarks (`header`, `nav` labelled, `main`, `aside`); one `h1` per screen; visible 3-px focus ring; native controls (`select`, `dialog`, `input type=date/email`); labels for every field (visually hidden where the design shows none); errors in text with `role=alert`, `aria-invalid`, `aria-describedby`, focus moved to first invalid field; status = icon + word; toasts in a polite live region; tabs use `role=tablist/tab` + `aria-selected`; filter pills `aria-pressed`; menus `aria-haspopup/expanded`, Esc closes; drawer/dialog Esc; clickable rows are focusable with Enter/Space; chart has `role=img` + text label + "View as table"; touch targets ≥44 px; `prefers-reduced-motion` honoured; `prefers-color-scheme` + manual theme; swipe has button/keyboard equivalents.

## Known gaps (honest)
- Not tested with a real screen reader (VoiceOver/TalkBack/NVDA); only structure and ARIA reviewed by code and script.
- Menus/drawer have basic focus handling but no full focus trap/return in every path (native `<dialog>` does trap).
- Tab order and zoom-to-400% checked by layout reasoning, not by exhaustive manual test.
- Swahili and other languages not designed yet; reading level targets plain English.
- Colour-blind simulation not run; mitigated by redundant icons/words.

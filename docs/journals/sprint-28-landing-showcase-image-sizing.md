# Sprint 28 — Landing showcase image sizing

## Scope and acceptance

Fix the oversized vertical restaurant showcase imagery reported on desktop and preserve a balanced layout as the viewport changes.

- Give desktop and tablet showcase images a definite, bounded height so intrinsic source dimensions cannot make image cards too tall.
- Preserve cover crops and centered food imagery.
- Keep mobile cards compact with square thumbnails and no horizontal overflow.
- Complete an independent CSS review and run the full suite with MySQL.

## Owners and decisions

- Principal engineer `/root`: diagnosis, CSS integration, MySQL verification, review, and release.
- Independent reviewer `/root/card_layout_audit`: CSS root-cause review.
- Independent QA `/root/card_layout_qa`: responsive breakpoint and cascade review.
- Root cause: showcase images declared `width: 100%`, `aspect-ratio`, and `object-fit`, but no definite height. Intrinsic image dimensions could still yield a tall image area in rendered cards.
- Use a responsive desktop/tablet height capped at `10rem` (160px). At the mobile breakpoint, keep `5rem` square thumbnails.

## Implementation

- `public/css/saas-landing.css`: cap desktop image heights at 128–160px with a responsive clamp, retain cover cropping, set a tablet-specific clamp, and retain 80px square mobile thumbnails.

## QA and verification

- Independent QA confirmed the style cascade at desktop, tablet, and mobile breakpoints. No overflow or sizing defect found; the first square food image is intentionally cropped to fit the landscape card.
- Full MySQL suite: **231 tests / 2,302 assertions passed**.
- `vendor/bin/pint --dirty --format agent`: passed.
- `git diff --check`: passed.
- In-app preview was queued at `http://localhost:8000/`; no reliable automated pixel screenshot was available in this environment.

## Remaining risks

- Food imagery uses `object-fit: cover`; portions near the image edges may be cropped to preserve the landscape card shape.

Implementation commit: [`ddff037`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/ddff037), pushed to `main`.

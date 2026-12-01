# Sprint 5 QR print exports

The restaurant workspace offers authenticated SVG, PNG, and PDF downloads for active managed QR codes and the existing default code. Owners and managers can print a branded A6 card with the restaurant name, table or code label, a scan instruction, and a readable link. Both download and print paths encode the configured application origin and the stable `/q/{key}` endpoint.

## Rendering and privacy

- `RenderRestaurantQrExport` uses Endroid QR Code 6.2 with high error correction and a quiet zone at least four modules wide. Invalid historical color pairs fall back to black on white. The optional center overlay is a small tenant-scoped raster logo from private media. Foreign logos and local paths are excluded from the returned files.
- `RestaurantQrPrintController` resolves the restaurant from current membership, checks appearance permissions, and scopes managed codes to that restaurant. The draft print flow requires login. It does not make a draft menu or QR redirect available to guests.
- FPDF 1.9 produces the A6 download. It requires PHP GD and zlib. The browser print view retains full Unicode labels, while the core PDF font uses transliterated text with an ASCII fallback for unsupported scripts. Long labels are shortened to fit; the full text remains in the browser view and PDF title metadata.
- PDF files are generated per request. Temporary raster data is closed automatically, and download responses prevent browser and shared-proxy caching. Print supports the browser's built-in action and requires no build step.

## Verification

`php artisan test --filter=RestaurantQrPrintTest` passes five tests and 53 assertions covering PNG/SVG/PDF responses, exact canonical QR data, quiet zone, validation, draft and legacy keys, configured colors, and tenant/logo isolation. Composer manifest and platform requirements passed. An A6 PDF with a normal table label and a stress case with long labels were rendered at 160 dpi and inspected for clipping and legibility. ZXing decoded the PNG and both rendered PDFs to the expected canonical URL. A physical scan of a printed card remains a staging task.

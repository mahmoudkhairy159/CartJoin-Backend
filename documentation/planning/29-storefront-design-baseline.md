# Storefront design baseline v1

Captured 18 November 2026 for the first design editor release. The deployed public HTML at https://cart-join.mahmoud-khairy.com/ returned title “CartJoin · Storefront”, favicon cartjoin-mark.svg and initial theme-color #0B0B0C. This baseline records the existing frontend source for the translated and theme-specific values. It also preserves the tenant's existing logo configuration as the inherited logo when present.

| Field | Baseline |
|---|---|
| Header and footer brand | CartJoin |
| Logo | Existing storefront settings logo, or bundled cartjoin-mark.svg with CartJoin wordmark |
| Document title | CartJoin · Storefront at entry. Existing route titles follow navigation. |
| Hero heading (EN) | Every stall, one doorstep |
| Hero description (EN) | Noor Market gathers independent makers, ateliers and importers into a single storefront. One checkout, one invoice, many hands behind every parcel. |
| Hero calls to action (EN) | Shop the edit / Meet the makers |
| Hero heading (AR) | كل دكان، إلى بابك |
| Hero description (AR) | سوق نور يجمع الحرفيين والمشاغل والمستوردين المستقلين في واجهة واحدة. دفعة واحدة، فاتورة واحدة، وأيادٍ كثيرة خلف كل طرد. |
| Hero calls to action (AR) | تسوّق التشكيلة / تعرّف على الصنّاع |
| Noir canvas / primary text / accent / accent text | #0b0b0c / #f2efe9 / #d8b978 / #0b0b0c |
| Ivory canvas / primary text / accent / accent text | #f3f0ed / #181615 / #735724 / #faf8f6 |

Source in CartJoin-Storefront-Frontend is src/index.html, src/styles/_tokens.scss, src/app/layout/header/header.component.ts, src/app/layout/footer/footer.component.ts, src/app/features/home/home.component.html and public/i18n/{en,ar}.json. Hero media and product cards are driven by current catalog data. Buyers retain their selected language and Noir/Ivory preference.

## Verification

Playwright confirmed the deployed homepage's rendered English and Arabic headings, Arabic direction, CartJoin title, bundled logo and Ivory palette. This baseline covers the first design editor fields.

Two local tenants on the same storefront build saved and previewed distinct draft names, logos, localized hero copy and Noir and Ivory palettes. Public settings still returned inherited values before publication. After publish, the storefront rendered each tenant's own name, logo, English and Arabic heading, description and CTA labels. Browser checks compared the computed background, text, accent and accent text colors in both palettes against the values entered in the editor. Both tenants returned to the baseline after publishing their resets. The first reset left the second tenant's published design in place.

Local API verification also checked 409 for a stale draft revision, 422 for an insecure logo URL, and separate tenant preview bindings. The migration ran on an isolated SQLite copy.

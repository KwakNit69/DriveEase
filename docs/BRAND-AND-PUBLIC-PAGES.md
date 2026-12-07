# DriveEase identity and public pages

Evergreen #173e32, lime #dcebab and warm white #f7f8f2. The original SVG monogram forms a D from a road, with an outward directional accent.

Assets:

- `frontend/assets/brand/driveease-logo.svg`: primary vector wordmark.
- `frontend/assets/brand/driveease-logo-light.svg`: light wordmark for dark backgrounds.
- `frontend/assets/brand/driveease-icon.svg`: standalone mark/favicon.
- `frontend/assets/brand/coastal-drive.png`: illustrative hero, created with the built-in image-generation tool and saved into the project.
- Licensed category photos include author/source/license links in the homepage's Image credits disclosure. They represent vehicle categories rather than live availability/pricing.

The root opens the landing page. Landing, login and registration share the identity. Workspace sidebar/mobile toolbar, vehicle catalog and frontend favicons use the same logo/icon. Authentication API paths and form fields remain compatible. Password visibility, keyboard focus, reduced-motion styling, responsive navigation and clear invalid-login messages are included. Forms use POST even if JavaScript fails, avoiding credentials in query strings.

Verified desktop and phone layouts, no horizontal overflow, mobile navigation, password visibility, live image/logo loading, login error feedback, favicon references and branded authenticated workspace. Customer data and operational workflows were not changed.

Deploy `backend/storage/backups/deployment/infinity-brand-update.zip` through the authenticated file manager into htdocs. It contains frontend/branding files and the root redirect, without credentials, database dumps or customer uploads.

## Hero generation prompt

Built-in image-generation mode. Final prompt:

> Use case: product-mockup. Create a sophisticated original automotive editorial photograph for DriveEase car rental website hero. Wide landscape 1536x1024. A beautiful modern unbranded dark forest green compact SUV, clean elegant contemporary vehicle with no visible manufacturer logo or badges and a blank plate, parked at a quiet sunlit coastal overlook, subtle Philippine tropical coastline in background, soft muted olive vegetation, pale sky and warm limestone ground, morning sunlight, premium natural commercial photography with restrained contrast, realistic proportions, front three-quarter view facing left, car mostly in right-center of frame, plenty of airy background, cinematic but quiet, minimalist upscale editorial aesthetic. No text, typography, watermark, people, flags, labels, logos, or UI overlays. This is an illustrative brand hero, not a specific rental unit.

The logo and icons are original code-native SVG assets.

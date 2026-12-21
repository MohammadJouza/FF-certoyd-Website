CERTOYD WEBSITE

Open index.html in a modern browser. Keep the assets folder beside the HTML pages. The Home and Services pages use the text provided in the original message and attached markdown file, with no added marketing copy. Headings retain the supplied wording and capitalization. Navigation, form controls and technical status labels are interface elements.

CONTACT FORM
The form validates required fields and downloads a local text inquiry. It does not send email or transmit information. Before deployment, connect a contact service or backend in assets/js/script.js.

The supplied official Certoyd wordmark is used on both pages. Its white background and surrounding empty margins have been removed; the original wordmark itself is preserved. The mock certificate illustration remains a decorative CSS graphic, and the browser tab uses the supplied Certoyd favicon.

REGION CAROUSEL
The home page shows six countries per slide. As soon as the country cards enter the viewport, the carousel automatically slides to the other six after 0.75 seconds without hovering, then slides back after approximately one second and waits 4.6 seconds before repeating while visible. Manual arrows and pagination remain; the region search has been removed. The category tabs and pause button have been removed as requested. The system reduced-motion preference disables autoplay.

SERVICE ICONS
The six service icons are original Bootstrap Icons (https://icons.getbootstrap.com/), embedded as inline SVGs in both pages for offline use. MIT license included at assets/BOOTSTRAP-ICONS-LICENSE.txt.

SOCIAL MEDIA
X (Twitter), Instagram and LinkedIn official Bootstrap brand icons are displayed in the footer. No account URLs were provided, so the icons are not links until the official account URLs are supplied.

SOURCE STRUCTURE
- index.html, services.html, blogs.html: public pages
- assets/css/styles.css: shared styles; :root contains the responsive heading sizes
- assets/js/script.js: public navigation, region carousel, and inquiry draft
- assets/js/blogs.js: public news feed
- assets/js/floating-contact.js: visitor contact shortcuts
- assets/images/: logo, favicon, and the original transparent banner artwork
- admin/: private news administration UI; api/: PHP endpoint and internal CMS
- services.webp and blogs.webp are referenced locally; keep the images folder intact.
The website can be previewed locally, but publishing news requires a PHP hosting
environment. See START_HERE_AR.txt outside the website directory for deployment.

ICON ASSETS
The six mission and value icons are linked SVG files in assets/images/icons/.
That folder also contains reusable standalone copies of the original service,
footer, region-arrow and floating-contact SVGs. These existing icons retain
their inline SVGs on the live pages so their inherited colors and hover styles
are preserved. Lucide and Bootstrap license notices are in assets/.

IMAGE OPTIMIZATION
The two original frosted-blue banners are supplied as compressed transparent
WebP files at 930 × 620 pixels (2× their usual display size). The logo, favicons,
and SVG icons remain in their original formats.

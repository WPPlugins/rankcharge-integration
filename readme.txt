=== RankCharge Integration ===
Contributors: rankcharge
Tags: seo, publishing, rest-api, automation, headless
Requires at least: 5.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish RankCharge articles to your WordPress site automatically, using an Integration Key you control.

== Description ==

RankCharge Integration adds a secure REST endpoint to your WordPress site so
[RankCharge](https://rankcharge.co) can publish or update posts remotely.

Authentication is a single Integration Key generated in your WordPress admin.
The key is stored as a one-way fingerprint. It is shown once so you can paste
it into RankCharge, then hidden after the first article arrives.

= What it does =

* Creates and updates posts by slug, so a retry updates the existing post
  instead of creating a duplicate.
* Sets the featured image from the article's hero image, including alt text,
  and imports inline images into your media library.
* Writes title, description, and focus keyword to Yoast SEO, Rank Math,
  SEOPress, and All in One SEO.
* Moves JSON-LD structured data into the page head instead of leaving script
  tags in the post body.
* Applies a default category, tags, author, and publish status that you choose.
* Shows a Recent Activity log of every request — accepted or rejected.

= Privacy =

This plugin does not collect or transmit visitor data. It only receives article
content from RankCharge and writes it to your site. The activity log stores no
IP addresses.

== External services ==

This plugin works with [RankCharge](https://rankcharge.co), an SEO content
service. You need a RankCharge account for it to do anything.

* **Receiving articles.** RankCharge sends article content (title, slug, HTML,
  meta description, focus keyword, image URLs) to this site's
  `rankcharge/v1/publish` endpoint when an article is ready. This only happens
  after you paste the Integration Key into RankCharge, and stops as soon as you
  generate a new key or deactivate the plugin.
* **Downloading images.** When an article arrives, the plugin downloads its
  featured image and inline images from the URLs in the article into your media
  library. These are usually stock photos hosted by Pexels
  (`images.pexels.com`). Only the image file is requested; no data about your
  site or visitors is sent.

RankCharge [terms of service](https://rankcharge.co/terms) and
[privacy policy](https://rankcharge.co/privacy).
Pexels [terms](https://www.pexels.com/terms-of-service/) and
[privacy policy](https://www.pexels.com/privacy-policy/).

== Installation ==

1. In your WordPress admin, open **Plugins → Add New**, search for
   **RankCharge**, then click **Install Now** and **Activate**.
2. Open **RankCharge** in your WordPress admin sidebar.
3. Copy the **Integration Key**.
4. In RankCharge, open Integrations → WordPress and paste the key.

== Frequently Asked Questions ==

= Where do I find the Integration Key? =

In your WordPress admin, open **RankCharge** in the left sidebar. The key is at
the top of that screen.

= Why can't I see my Integration Key any more? =

The key is stored as a fingerprint rather than readable text. It is shown once
when generated, then hidden after your first article arrives (or after seven
days). If you no longer have it, generate a new one.

= What endpoints does the plugin expose? =

* `GET /wp-json/rankcharge/v1/ping` — connection test (public)
* `POST /wp-json/rankcharge/v1/publish` — create or update an article

Publish requires the Integration Key as `Authorization: Bearer <key>` or
`X-API-Key`.

== Changelog ==

= 1.0.2 =
* "Tested up to" is declared only in the readme, as Plugin Check requires.
* Documented why the WPML language and content-restore queries write to the database directly.

= 1.0.1 =
* Settings screen styles and scripts now load as files, only on the RankCharge screen.
* Uninstall also clears the scheduled featured-image retry.

= 1.0.0 =
* Initial release.

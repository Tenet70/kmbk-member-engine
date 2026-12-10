=== KMBK Member Engine ===
Contributors: tenet70
Tags: membership, paywall, stripe, restrict content, members, invoices, access rules
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create free, fixed-duration, and paid memberships with Stripe & Offline payments, bulk access rules, menu visibility, REST/RSS protection, printable invoices, and MRR analytics.

== Description ==

KMBK Member Engine is a modern, lightweight, customizable WordPress membership plugin designed for creators, businesses, communities, and agencies.

= Core Features (Free) =

* Free, fixed-duration (days), and one-time paid membership plans with optional Setup Fees, custom roles, feature lists, featured badges, and custom post-join redirects
* Built-in Free, Stripe (Checkout Sessions, instant return verification, Billing Portal, Cancel-at-Period-End & Resume, zero-decimal currency support, strict HMAC-SHA256 webhooks), and Offline / Manual payment gateways
* Bulk Access Rules to lock entire Categories, Tags, Custom Post Types, or URL wildcard patterns (`/courses/*`)
* Navigation Menu Item Visibility (Everyone, Logged-In, Logged-Out, Any Member, Non-Member, or specific Plan)
* Hardened REST API, RSS feed, excerpt, and comment locking on restricted posts plus 1-click Private Site Mode
* One-click page protection inside Plans, the Pages/Posts **Member Access** column, per-post meta box, `[kmbk_member_engine_restrict]` shortcode, and Gutenberg blocks
* Dashboard analytics (MRR, 30-day revenue, 30-day churn, 6-month revenue chart, active members by plan)
* Member & Payment search, filters, pagination, inline edit, CSV export, tax rate calculation, and auto-numbered printable HTML invoices
* Branded HTML emails (Welcome, Admin New Member Alert, Expiring-Soon Reminders), Branded Lost Password page, and built-in checkout honeypot
* Theme-overridable templates (`your-theme/kmbk-member-engine/*.php`) and extensible WordPress hooks

= KMBK Member Engine Pro (Optional Add-On) =

Upgrade anytime with **KMBK Member Engine Pro** to unlock recurring subscriptions & free trials, PayPal & Square gateways, Coupons & Discount Codes, Content Dripping, Protected Digital Downloads, Team/Group Seats, Self-Service Plan Switching, Member Directory, Failed Payment Dunning Emails, Cloudflare Turnstile & Email Verification, HMAC-SHA256 Outbound Webhooks, Admin REST API, Activity Log, Custom Frontend Profile replacing `/wp-admin/profile.php`, custom signup fields, advanced branding & Custom CSS, and 1-click updates via **KMBK License Engine**.

== Installation ==

1. Upload the `kmbk-member-engine` folder to `/wp-content/plugins/` (or upload `kmbk-member-engine.zip` via **Plugins → Add New → Upload Plugin**) and activate it in WordPress.
2. Navigate to **KMBK Member Engine → Settings → General & Pages** and click **Auto-Create Missing Pages**.
3. Create plans in **KMBK Member Engine → Plans**, configure optional bulk rules in **Access Rules**, and connect Stripe or Offline payments under **Settings → Payment Gateways**.

== Changelog ==

= 1.1.0 =
* Security: Strict fail-closed webhook signature verification on Stripe; REST API, RSS feed, excerpt, and comment content-leak locking; Private Site Mode; checkout honeypot.
* Billing: Added Offline / Manual Payments gateway with 1-click Mark Paid, Stripe instant return verification, Cancel-at-Period-End with Resume, Setup Fees, Fixed-Duration (days) plans, zero-decimal currency fix, flat Tax Rate, and printable auto-numbered HTML Invoices.
* Access Control: Added Bulk Access Rules (Categories, Tags, CPTs, URL wildcard patterns) and WordPress Navigation Menu Visibility controls.
* Admin & Emails: Added MRR/churn/6-month revenue dashboard charts, Member & Payment search/filters/pagination/CSV export/inline edit, Branded HTML email wrapper, Admin New Member & Expiring-Soon Reminder emails, and Branded Lost Password page.
* Rebranding & Migration: Completed full migration from legacy pre-rename identifiers to KMBK Member Engine (`_kmbkmb_*`) with automatic one-time database meta migration.

= 1.0.0 =
* Initial release with Free & Stripe gateways, free and one-time paid plans, one-click page & inline content restriction, Gutenberg blocks, core branding customizer, Welcome email template, and KMBK Member Engine Pro extensibility hooks.

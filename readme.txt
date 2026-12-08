=== MemberCraft ===
Contributors: tenet70
Tags: membership, paywall, stripe, restrict content, members
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create free and one-time paid memberships with Stripe, protect pages or inline content in one click, and customize styling for any WordPress theme.

== Description ==

MemberCraft is a modern, lightweight, customizable WordPress membership plugin designed for creators, businesses, communities, and agencies.

= Core Features (Free) =

* Free and one-time paid membership plans with custom roles, feature lists, featured badges, and custom post-join redirects
* Built-in Free gateway and Stripe hosted Checkout Sessions + Customer Billing Portal + HMAC-SHA256 verified webhooks
* One-click page protection inside Plans and directly from the Pages/Posts **Member Access** column
* Per-page/post restriction meta box (require login redirect, paywall box, word-count teaser + paywall, or custom redirect)
* Partial content gating via `[membercraft_restrict]` shortcode or the **MemberCraft Restricted Content** Gutenberg block
* One-click starter page setup for Pricing/Join, Checkout, Member Account, and Branded Login pages
* Core brand styling controls (primary, hover, and accent colors, card border radius, and default paywall copy)
* Customizable Welcome Email with merge tags
* Theme-overridable templates (`your-theme/membercraft/*.php`) and extensible WordPress hooks

= MemberCraft Pro (Optional Add-On) =

Upgrade anytime with **MemberCraft Pro** to unlock recurring subscriptions & free trials, PayPal and Square gateways, a custom frontend member profile (`[membercraft_profile]`) replacing `/wp-admin/profile.php`, custom signup fields, advanced branding & Custom CSS, and payment receipt & cancellation emails.

== Installation ==

1. Upload the `membercraft` folder to `/wp-content/plugins/` (or upload `membercraft.zip` via **Plugins → Add New → Upload Plugin**) and activate it in WordPress.
2. Navigate to **MemberCraft → Settings → General & Pages** and click **Auto-Create Missing Pages**.
3. Create plans in **MemberCraft → Plans** and connect Stripe under **MemberCraft → Settings → Payment Gateways**.

== Changelog ==

= 1.0.0 =
* Initial release with Free & Stripe gateways, free and one-time paid plans, one-click page & inline content restriction, Gutenberg blocks, core branding customizer, Welcome email template, and MemberCraft Pro extensibility hooks.

# KMBK Member Engine

A lightweight, modern, customizable WordPress membership plugin for **free and one-time paid memberships** with **Stripe** built in, one-click page gating, Gutenberg blocks, and extensible **KMBK Member Engine Pro** add-on support — zero Composer/npm build dependencies required to install.

## Key Features

- **Free & One-Time Paid Membership Plans:** Free tiers (instant activation or admin approval) and one-time paid passes with custom pricing, feature lists, featured badges, custom WordPress role assignment, and per-plan post-join redirect URLs.
- **Built-in Stripe & Free Gateways + Pluggable Architecture:**
  - **Free Gateway:** Instant or approval-based enrollment for free plans.
  - **Stripe:** Hosted Checkout Sessions, optional Stripe Price ID overrides, Customer Billing Portal, and HMAC-SHA256 signature-verified webhooks.
  - **Extensible:** Register additional gateways via the `kmbk_member_engine_register_gateways` filter (or install **KMBK Member Engine Pro** for PayPal & Square).
- **One-Click Page & Content Gating:**
  - **Plan-Level Page Assignment:** Add existing pages (or create and lock brand-new members-only pages) directly inside **KMBK Member Engine → Plans → Edit Plan**, or click **+ Lock** in the **Member Access** column on WordPress **Pages / Posts**.
  - **Per-Post Editor Meta Box:** Restrict any Page, Post, or public Custom Post Type — require login redirect, show an in-place paywall box, show a configurable teaser + paywall, or redirect to a custom URL.
  - **Inline Content Gating:** Lock specific sections inside a page with `[kmbk_member_engine_restrict plans="pro"]...[/kmbk_member_engine_restrict]` or the **KMBK Member Engine Restricted Content** Gutenberg block.
- **One-Click Page Setup & Admin Dashboard:**
  - Auto-create and assign your Pricing/Join, Checkout, Member Account, and Login pages in one click.
  - Dedicated **KMBK Member Engine** admin dashboard for managing Plans, Members, and Payments with multi-currency support and optional clean uninstall cleanup.
- **Core Styling, Emails & Developer Extensibility:**
  - **Styling & Branding Tab:** Customize Primary, Primary Hover, and Accent colors, card border radius, and default paywall heading, message, CTA button, and login prompt copy.
  - **Welcome Email:** Customizable automated welcome email with merge tags (`{site_name}`, `{user_name}`, `{user_email}`, `{plan_name}`, `{amount}`, `{transaction_id}`, `{account_url}`).
  - **Theme Template Overrides:** Copy any file from `templates/` into `your-theme/kmbk-member-engine/` to customize markup completely.

## Optional Add-On: KMBK Member Engine Pro

Install the **KMBK Member Engine Pro** add-on alongside KMBK Member Engine to unlock:
- **PayPal & Square Payment Gateways** (Checkout, Subscriptions, Payment Links & Webhooks)
- **Recurring Subscriptions & Free Trial Days**
- **Custom Frontend Member Profile (`[kmbk_member_engine_profile]`)** with photo upload, automatic replacement of `/wp-admin/profile.php`, and WP Admin bar hiding
- **Custom Signup & Profile Fields Builder**
- **Full Branding Palette, Button Shapes, Paywall Layouts & Custom CSS**
- **Payment Receipt & Cancellation Email Templates**
- **Automatic WordPress Updates**

## Installation & Quick Start

1. Zip the `kmbk-member-engine/` folder and upload it via **WordPress Admin → Plugins → Add New → Upload Plugin** (or copy directly into `wp-content/plugins/kmbk-member-engine`).
2. Activate **KMBK Member Engine**.
3. Go to **KMBK Member Engine → Settings → General & Pages** and click **Auto-Create Missing Pages**.
4. Create your free and/or one-time paid plans under **KMBK Member Engine → Plans**.
5. Connect **Stripe** under **KMBK Member Engine → Settings → Payment Gateways**.
6. Configure your Stripe webhook endpoint pointing to:
   - `https://yoursite.com/wp-json/kmbk-member-engine/v1/webhooks/stripe`

## Shortcodes & Gutenberg Blocks

| Shortcode | Purpose |
| --- | --- |
| `[kmbk_member_engine_pricing]` (or `[kmbk_member_engine_join]`) | Responsive pricing & join cards (`plans`, `columns`, `button_text`) |
| `[kmbk_member_engine_checkout]` | Direct join/checkout form (`plan="pro"`) |
| `[kmbk_member_engine_account]` | Member dashboard, Stripe Billing Portal button, cancellation, payment history |
| `[kmbk_member_engine_login]` | Branded login form (`redirect="..."`) |
| `[kmbk_member_engine_restrict plans="pro"]...[/kmbk_member_engine_restrict]` | Partial-page content gating |

Native blocks in the Block Editor: **KMBK Member Engine Pricing Table** and **KMBK Member Engine Restricted Content**.

## Developer Hooks

- **Actions:** `kmbk_member_engine_loaded`, `kmbk_member_engine_plan_created`, `kmbk_member_engine_plan_updated`, `kmbk_member_engine_plan_deleted`, `kmbk_member_engine_membership_activated`, `kmbk_member_engine_membership_canceled`, `kmbk_member_engine_membership_expired`, `kmbk_member_engine_membership_status_changed`, `kmbk_member_engine_payment_completed`
- **Filters:** `kmbk_member_engine_register_gateways`, `kmbk_member_engine_user_can_access_post`, `kmbk_member_engine_locate_template`, `kmbk_member_engine_template_args`, `kmbk_member_engine_format_price`, `kmbk_member_engine_checkout_url`, `kmbk_member_engine_pricing_url`, `kmbk_member_engine_account_url`, `kmbk_member_engine_email_headers`

## License

KMBK Member Engine is open-source software licensed under the [GNU General Public License v2.0 or later](LICENSE) (`GPL-2.0-or-later`).

# MemberCraft

A lightweight, modern, customizable WordPress membership plugin for **free and one-time paid memberships** with **Stripe** built in, one-click page gating, Gutenberg blocks, and extensible **MemberCraft Pro** add-on support — zero Composer/npm build dependencies required to install.

## Key Features

- **Free & One-Time Paid Membership Plans:** Free tiers (instant activation or admin approval) and one-time paid passes with custom pricing, feature lists, featured badges, custom WordPress role assignment, and per-plan post-join redirect URLs.
- **Built-in Stripe & Free Gateways + Pluggable Architecture:**
  - **Free Gateway:** Instant or approval-based enrollment for free plans.
  - **Stripe:** Hosted Checkout Sessions, optional Stripe Price ID overrides, Customer Billing Portal, and HMAC-SHA256 signature-verified webhooks.
  - **Extensible:** Register additional gateways via the `membercraft_register_gateways` filter (or install **MemberCraft Pro** for PayPal & Square).
- **One-Click Page & Content Gating:**
  - **Plan-Level Page Assignment:** Add existing pages (or create and lock brand-new members-only pages) directly inside **MemberCraft → Plans → Edit Plan**, or click **+ Lock** in the **Member Access** column on WordPress **Pages / Posts**.
  - **Per-Post Editor Meta Box:** Restrict any Page, Post, or public Custom Post Type — require login redirect, show an in-place paywall box, show a configurable teaser + paywall, or redirect to a custom URL.
  - **Inline Content Gating:** Lock specific sections inside a page with `[membercraft_restrict plans="pro"]...[/membercraft_restrict]` or the **MemberCraft Restricted Content** Gutenberg block.
- **One-Click Page Setup & Admin Dashboard:**
  - Auto-create and assign your Pricing/Join, Checkout, Member Account, and Login pages in one click.
  - Dedicated **MemberCraft** admin dashboard for managing Plans, Members, and Payments with multi-currency support and optional clean uninstall cleanup.
- **Core Styling, Emails & Developer Extensibility:**
  - **Styling & Branding Tab:** Customize Primary, Primary Hover, and Accent colors, card border radius, and default paywall heading, message, CTA button, and login prompt copy.
  - **Welcome Email:** Customizable automated welcome email with merge tags (`{site_name}`, `{user_name}`, `{user_email}`, `{plan_name}`, `{amount}`, `{transaction_id}`, `{account_url}`).
  - **Theme Template Overrides:** Copy any file from `templates/` into `your-theme/membercraft/` to customize markup completely.

## Optional Add-On: MemberCraft Pro

Install the **MemberCraft Pro** add-on alongside MemberCraft to unlock:
- **PayPal & Square Payment Gateways** (Checkout, Subscriptions, Payment Links & Webhooks)
- **Recurring Subscriptions & Free Trial Days**
- **Custom Frontend Member Profile (`[membercraft_profile]`)** with photo upload, automatic replacement of `/wp-admin/profile.php`, and WP Admin bar hiding
- **Custom Signup & Profile Fields Builder**
- **Full Branding Palette, Button Shapes, Paywall Layouts & Custom CSS**
- **Payment Receipt & Cancellation Email Templates**
- **Automatic WordPress Updates**

## Installation & Quick Start

1. Zip the `membercraft/` folder and upload it via **WordPress Admin → Plugins → Add New → Upload Plugin** (or copy directly into `wp-content/plugins/membercraft`).
2. Activate **MemberCraft**.
3. Go to **MemberCraft → Settings → General & Pages** and click **Auto-Create Missing Pages**.
4. Create your free and/or one-time paid plans under **MemberCraft → Plans**.
5. Connect **Stripe** under **MemberCraft → Settings → Payment Gateways**.
6. Configure your Stripe webhook endpoint pointing to:
   - `https://yoursite.com/wp-json/membercraft/v1/webhooks/stripe`

## Shortcodes & Gutenberg Blocks

| Shortcode | Purpose |
| --- | --- |
| `[membercraft_pricing]` (or `[membercraft_join]`) | Responsive pricing & join cards (`plans`, `columns`, `button_text`) |
| `[membercraft_checkout]` | Direct join/checkout form (`plan="pro"`) |
| `[membercraft_account]` | Member dashboard, Stripe Billing Portal button, cancellation, payment history |
| `[membercraft_login]` | Branded login form (`redirect="..."`) |
| `[membercraft_restrict plans="pro"]...[/membercraft_restrict]` | Partial-page content gating |

Native blocks in the Block Editor: **MemberCraft Pricing Table** and **MemberCraft Restricted Content**.

## Developer Hooks

- **Actions:** `membercraft_loaded`, `membercraft_plan_created`, `membercraft_plan_updated`, `membercraft_plan_deleted`, `membercraft_membership_activated`, `membercraft_membership_canceled`, `membercraft_membership_expired`, `membercraft_membership_status_changed`, `membercraft_payment_completed`
- **Filters:** `membercraft_register_gateways`, `membercraft_user_can_access_post`, `membercraft_locate_template`, `membercraft_template_args`, `membercraft_format_price`, `membercraft_checkout_url`, `membercraft_pricing_url`, `membercraft_account_url`, `membercraft_email_headers`

## License

MemberCraft is open-source software licensed under the [GNU General Public License v2.0 or later](LICENSE) (`GPL-2.0-or-later`).

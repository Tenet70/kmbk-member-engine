# KMBK Member Engine

A lightweight, modern, customizable WordPress membership plugin for **free, fixed-duration, and one-time paid memberships** with **Stripe** and **Offline / Manual** billing built in, bulk access rules, menu item visibility, REST/RSS/comments protection, printable invoices, revenue/MRR analytics, Gutenberg blocks, and extensible **KMBK Member Engine Pro** add-on support — zero Composer/npm build dependencies required to install.

## Key Features (v1.1.0)

- **Membership Plans & Flexible Pricing:** Free tiers (instant activation or admin approval), one-time paid passes, optional **Setup Fees**, **Fixed-Duration Access (Days)** with automatic expiration, custom WordPress role sync, feature lists, featured badges, and per-plan post-join redirect URLs.
- **Built-in Payment Gateways + Pluggable Architecture:**
  - **Free Gateway:** Instant or approval-based enrollment for free plans.
  - **Stripe:** Hosted Checkout Sessions with instant return verification, optional Stripe Price ID overrides, Customer Billing Portal, Cancel-at-Period-End with self-service **Resume**, setup fees, tax / Stripe Automatic Tax, zero-decimal currency support (JPY/KRW), and strict HMAC-SHA256 verified webhooks.
  - **Offline / Manual Payments:** Bank transfer, check, or cash checkout instructions with 1-click **Mark Paid** admin approval that auto-activates the membership.
  - **Extensible:** Register additional gateways via `kmbk_member_engine_register_gateways` (or install **KMBK Member Engine Pro** for PayPal & Square).
- **Complete Content, Menu & API Protection:**
  - **Bulk Access Rules:** Protect entire **Categories**, **Tags**, **Custom Post Types**, or **URL Wildcard Patterns** (e.g. `/courses/*`) from **KMBK Member Engine → Access Rules**.
  - **One-Click Page & Post Gating:** Lock pages directly from Plans, the Pages/Posts **Member Access** column, or the per-post editor meta box (require login, paywall box, teaser + paywall, or custom redirect).
  - **Navigation Menu Visibility:** Show/hide individual WordPress menu items for Everyone, Logged-In, Logged-Out, Any Member, Non-Members, or specific Plans.
  - **Hardened Leak Prevention:** Automatically locks **WP REST API** responses, **RSS feeds**, **Excerpts**, and **Comments** on restricted posts, plus a 1-click **Private Site Mode**.
  - **Inline Content Gating:** Lock sections inside a page with `[kmbk_member_engine_restrict plans="pro"]...[/kmbk_member_engine_restrict]` or the **KMBK Member Engine Restricted Content** Gutenberg block.
- **Analytics, Management, Tax & Invoices:**
  - **MRR & Churn Dashboard:** Track Monthly Recurring Revenue (MRR), 30-day revenue, 30-day cancellations, 6-month revenue bar chart, and active members per plan.
  - **Search, Filters, Inline Edit & CSV Export:** Search, filter, paginate, inline-edit expiration/plan/status, and export Members and Payments to CSV.
  - **Tax Rates & Printable HTML Invoices:** Configure flat tax percentage and business/tax ID details; auto-numbered invoices (`INV-YYYY-00001`) with a print/Save-as-PDF view for members and admins.
- **Branded Emails, Lost Password & Spam Protection:**
  - **Branded HTML Email Layout:** Responsive HTML email wrapper styled with your site's primary color, plus **Admin New Member Alerts** and automated daily **Expiring-Soon Reminders**.
  - **Branded Password Reset:** Built-in `[kmbk_member_engine_lost_password]` shortcode + starter page generator.
  - **Built-in Honeypot:** Silent bot trap on checkout/registration forms.
- **Theme Template Overrides:** Copy any file from `templates/` into `your-theme/kmbk-member-engine/` to customize markup completely.

## Optional Add-On: KMBK Member Engine Pro

Install **KMBK Member Engine Pro** alongside KMBK Member Engine to unlock:
- **PayPal & Square Payment Gateways** (Orders, Subscriptions & Webhooks)
- **Recurring Subscriptions & Free Trial Days**
- **Coupons & Discount Codes** (percentage/fixed, plan scoping, max uses, expiry, 100%-off free redemptions)
- **Content Dripping** (unlock restricted posts & bulk rules N days after joining with live countdown notice)
- **Protected Digital Downloads** (`[kmbk_member_engine_downloads]` with secure member-verified file streaming)
- **Team / Corporate Group Seats** (invite links, seat management, automatic revocation on owner cancel/expire)
- **Self-Service Plan Switching** (upgrade/downgrade directly from the Member Account Dashboard)
- **Searchable Member Directory** (`[kmbk_member_engine_directory]` with optional profile opt-in)
- **Failed Payment Dunning Emails**, **Cloudflare Turnstile**, **Free-Plan Email Verification**, **HMAC-SHA256 Outbound Webhooks**, **Authenticated Admin REST API**, and **Member Activity Log**
- **Custom Frontend Member Profile (`[kmbk_member_engine_profile]`)** replacing `/wp-admin/profile.php`, **Custom Signup Fields**, **Advanced Branding & Custom CSS**, and **1-Click Automatic Updates** via **KMBK License Engine**

## Installation & Quick Start

1. Upload `kmbk-member-engine.zip` via **WordPress Admin → Plugins → Add New → Upload Plugin** (or copy `kmbk-member-engine/` into `wp-content/plugins/`).
2. Activate **KMBK Member Engine**.
3. Go to **KMBK Member Engine → Settings → General & Pages** and click **Auto-Create Missing Pages**.
4. Create your plans under **KMBK Member Engine → Plans** and optional category/tag/CPT/URL rules under **Access Rules**.
5. Connect **Stripe** (and/or enable **Offline Payments**) under **KMBK Member Engine → Settings → Payment Gateways**.
6. Configure your Stripe webhook endpoint pointing to:
   - `https://yoursite.com/wp-json/kmbk-member-engine/v1/webhooks/stripe`

## Shortcodes & Gutenberg Blocks

| Shortcode | Purpose |
| --- | --- |
| `[kmbk_member_engine_pricing]` (or `[kmbk_member_engine_join]`) | Responsive pricing & join cards (`plans`, `columns`, `button_text`) |
| `[kmbk_member_engine_checkout]` | Direct join/checkout form (`plan="pro"`) |
| `[kmbk_member_engine_account]` | Member dashboard, Cancel/Resume, Stripe Billing Portal, printable invoices |
| `[kmbk_member_engine_login]` | Branded login form (`redirect="..."`) |
| `[kmbk_member_engine_lost_password]` | Branded password reset form |
| `[kmbk_member_engine_restrict plans="pro"]...[/kmbk_member_engine_restrict]` | Partial-page content gating |

Native blocks in the Block Editor: **KMBK Member Engine Pricing Table** and **KMBK Member Engine Restricted Content**.

## Developer Hooks

- **Actions:** `kmbk_member_engine_loaded`, `kmbk_member_engine_plan_created`, `kmbk_member_engine_plan_updated`, `kmbk_member_engine_plan_deleted`, `kmbk_member_engine_membership_activated`, `kmbk_member_engine_membership_canceled`, `kmbk_member_engine_membership_expired`, `kmbk_member_engine_membership_status_changed`, `kmbk_member_engine_payment_completed`, `kmbk_member_engine_payment_failed`, `kmbk_member_engine_coupon_redeemed`, `kmbk_member_engine_register_submenus`
- **Filters:** `kmbk_member_engine_register_gateways`, `kmbk_member_engine_user_can_access_post`, `kmbk_member_engine_restricted_notice`, `kmbk_member_engine_validate_checkout`, `kmbk_member_engine_calculate_checkout_totals`, `kmbk_member_engine_admin_nav_items`, `kmbk_member_engine_locate_template`, `kmbk_member_engine_template_args`, `kmbk_member_engine_format_price`, `kmbk_member_engine_checkout_url`, `kmbk_member_engine_pricing_url`, `kmbk_member_engine_account_url`, `kmbk_member_engine_email_headers`

## License

KMBK Member Engine is open-source software licensed under the [GNU General Public License v2.0 or later](LICENSE) (`GPL-2.0-or-later`).

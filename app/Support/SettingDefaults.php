<?php

namespace App\Support;

use Illuminate\Support\Arr;

class SettingDefaults
{
    public static function all(): array
    {
        return [
            'site' => [
                'name' => 'OCT Academy',
                'tagline' => 'Retina, OCT & uveitis education for ophthalmologists',
                'description' => 'Case-based ophthalmology education: OCT interpretation, retina, uveitis and FRCOphth / FRCS exam preparation for residents, fellows and ophthalmologists.',
                'homepage_id' => null,
                'about_page_id' => null,
                'contact_email' => null,
                'notification_email' => null,
                'timezone' => 'Europe/London',
                'medical_disclaimer' => 'Content on this website is for the education of medical professionals only. It does not constitute medical advice, and no doctor–patient relationship is created by its use. Images are de-identified and published for teaching purposes.',
                'registration_enabled' => true,
                'cookie_banner' => true,
            ],
            'doctor' => [
                'name' => 'Dr Alex Morgan',
                'credentials' => 'MD, FRCOphth',
                'role' => 'Consultant Ophthalmologist · Medical Retina & Uveitis',
                'short_bio' => 'Consultant ophthalmologist specialising in medical retina, OCT interpretation and uveitis, with a long-standing commitment to teaching residents and fellows.',
                'photo_id' => null,
                'same_as' => [],
            ],
            'branding' => [
                'logo_id' => null,
                'logo_dark_id' => null,
                'favicon_id' => null,
                'logo_text' => null,
                'logo_alt' => null,
                'logo_height' => 'md',
                'short_name' => null,
                'icon_background' => '#ffffff',
                'icon_set' => null,
                'og_image_id' => null,
            ],
            'theme' => [
                'primary' => '#12324f',
                'accent' => '#0f8b8d',
                'highlight' => '#d9822b',
                'background' => '#fbfaf7',
                'surface' => '#ffffff',
                'text' => '#1c2733',
                'heading_font' => 'newsreader',
                'body_font' => 'inter',
                'base_size' => 17,
                'radius' => 'md',
                'density' => 'comfortable',
                'button_style' => 'rounded',
                'header_style' => 'light',
                'header_sticky' => true,
                'footer_style' => 'dark',
                'container' => 'standard',
                'custom_css' => null,
                'color_mode' => 'system',
                'color_mode_switch' => true,
                'dark_background' => null,
                'dark_surface' => null,
                'dark_text' => null,
            ],
            'header' => [
                'show_search' => true,
                'show_account' => true,
            ],
            'footer' => [
                'about' => 'An independent educational resource for ophthalmologists in training and practice, focused on OCT, medical retina and uveitis.',
                'show_newsletter' => true,
                'copyright' => '© {year} {site}. All rights reserved.',
            ],
            'social' => [
                'linkedin' => null, 'x' => null, 'youtube' => null, 'instagram' => null,
                'researchgate' => null, 'orcid' => null, 'google_scholar' => null, 'facebook' => null,
            ],
            'seo' => [
                'title_template' => '%title% | %site%',
                'home_title' => null,
                'default_noindex' => false,
                'robots_extra' => null,
                'google_verification' => null,
                'bing_verification' => null,
                'twitter_handle' => null,
                'image_alt_fallback' => 'title',
                'schema_person' => true,
            ],
            'analytics' => [
                'enabled' => true,
                'retention_days' => 730,
                'exclude_staff' => true,
                'ga4_measurement_id' => null,
                'ga4_property_id' => null,
                'gsc_site_url' => null,
                'google_credentials' => null,
            ],
            'newsletter' => [
                'enabled' => true,
                'double_opt_in' => true,
                'from_name' => null,
                'from_email' => null,
                'send_rate_per_minute' => 20,
                'signup_heading' => 'Receive a new OCT case every week',
                'signup_text' => 'One carefully selected teaching case in your inbox each week — with the answer one click away. No spam; unsubscribe any time.',
                'track_opens' => true,
            ],
            'mail' => [
                'mailer' => null, 'host' => null, 'port' => 465, 'username' => null, 'password' => null,
                'encryption' => 'ssl', 'from_address' => null, 'from_name' => null,
            ],
            'security' => [
                'require_staff_mfa' => true,
                'turnstile_site_key' => null,
                'turnstile_secret' => null,
            ],
            'payments' => [
                'enabled' => false,
                'stripe_secret_key' => null,
                'stripe_webhook_secret' => null,
                'currency' => 'EUR',
                'currencies' => ['EUR', 'GBP', 'USD'],
                'prices_include_tax' => true,
                'automatic_tax' => false,
                'collect_tax_id' => true,
                'allow_promotion_codes' => true,
                'invoice_one_time' => false,
                'terms_url' => '/terms-of-sale',
                'refund_url' => '/refund-policy',
                'withdrawal_waiver' => true,
                'key_mode' => null,
                'webhook_endpoint_id' => null,
            ],
            'membership' => [
                'heading' => 'Become a member',
                'intro' => 'Unlock the complete teaching library: every case discussion, the full exam question bank, members-only videos, all courses and live webinars.',
                'faq' => [
                    ['question' => 'Can I cancel at any time?', 'answer' => 'Yes. Cancel from your account in two clicks; you keep access until the end of the period you have paid for.'],
                    ['question' => 'Do I get an invoice?', 'answer' => 'Yes. Every payment comes with a receipt and invoice by email, and all invoices are available in your account under Billing.'],
                    ['question' => 'Which payment methods are accepted?', 'answer' => 'All major credit and debit cards, Apple Pay and Google Pay, plus local methods such as SEPA Direct Debit, iDEAL and Bancontact where available. Payments are processed securely by Stripe.'],
                    ['question' => 'Is VAT included?', 'answer' => 'Prices shown include any applicable VAT. Business customers can add their VAT number at checkout.'],
                ],
            ],
            'certificates' => [
                'enabled' => true,
                'signatory_name' => null,
                'signatory_title' => null,
                'signature_id' => null,
                'statement' => 'has successfully completed the online course',
            ],
            'comments' => [
                'enabled' => true,
                'types' => ['case', 'article', 'video'],
                'moderation' => 'first',
                'require_verified' => true,
                'max_links' => 2,
                'blocked_words' => null,
                'edit_minutes' => 15,
                'notify_staff' => true,
                'guidelines' => 'Keep discussions professional and evidence-based. Never post information that could identify a patient.',
            ],
            'popups' => [
                'enabled' => true,
                'cooldown_minutes' => 10,
                'max_per_session' => 2,
                'exclude_paths' => null,
            ],
            'pwa' => [
                'enabled' => true,
                'install_prompt' => true,
            ],
            'admin' => [
                'fa_direction' => 'ltr',
            ],
            'backup' => [
                'schedule' => 'weekly',
                'keep' => 6,
                'include_media' => true,
                'include_consultations' => true,
            ],
            // Case Consultation Center (1.8). Off until a super administrator has created the
            // encryption keys and switched it on.
            'consultations' => [
                'mode' => 'off',                    // off | team (testing by the team only) | on
                'notice' => 'This service is not for emergencies.',
                'intro' => 'Send a de-identified ophthalmology case for an educational review or a second opinion from a verified reviewer. Your case, files and the answer are private to you and the reviewers handling it.',
                'eligibility' => 'verified',        // verified | members | stages
                'eligible_stages' => [],
                'max_open' => 3,
                'max_per_month' => 5,
                'max_files' => 20,
                'max_file_mb' => 25,
                'file_types' => ['jpg', 'png', 'webp', 'pdf'],
                'clamav' => true,
                'assignment' => 'manual',           // manual | claim
                'allow_transfer' => true,
                'max_follow_ups' => 3,
                'reopen_days' => 14,
                'max_reopens' => 1,
                'auto_close_answered_days' => 14,
                'info_reminder_days' => 7,
                'auto_close_info_days' => 21,
                'due_soon_hours' => 12,
                'notify_members' => true,
                'notify_reviewers' => true,
                'notify_managers' => true,
                'manager_email' => null,
                'grace_days' => 30,
                'draft_days' => 30,
                'consent_version' => 1,
                'consent_text' => "By submitting this case you confirm that:\n\n• this service is not for emergencies, and you will seek urgent care in person if needed;\n• the information and images are de-identified: no names, dates of birth, hospital numbers or recognisable faces;\n• if the case is about a patient, you have the patient’s permission to share it for this purpose;\n• the answer is given within the limits of the selected service and of the information provided.",
                'rights_text' => 'You keep all rights to the information and files you submit. They do not become the property of the site owner, are used only to handle this consultation, and are never published or reused (including for teaching) without your separate, explicit permission.',
                'sealed_keyring' => null,
            ],
            'system' => [
                'cron_token' => null,
                'last_cron_at' => null,
            ],
        ];
    }

    public static function flat(): array
    {
        $flat = [];
        foreach (static::all() as $group => $values) {
            foreach ($values as $k => $v) {
                $flat["$group.$k"] = $v;
            }
        }

        return $flat;
    }

    /** Settings stored encrypted at rest. */
    public static function encrypted(): array
    {
        return ['mail.password', 'analytics.google_credentials', 'security.turnstile_secret', 'payments.stripe_secret_key', 'payments.stripe_webhook_secret'];
    }

    public static function default(string $key): mixed
    {
        return Arr::get(static::all(), $key);
    }
}

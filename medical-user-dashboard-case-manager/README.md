# Medical User Dashboard & Case Manager

Production-ready WordPress plugin that provides a frontend medical user portal with registration/login, a responsive dashboard, case submission workflows, and full admin case management.

## Folder Structure

```text
medical-user-dashboard-case-manager/
├── medical-user-dashboard-case-manager.php
├── README.md
├── includes/
│   └── class-mudcm-plugin.php
└── assets/
    ├── css/
    │   ├── mudcm-frontend.css
    │   └── mudcm-admin.css
    └── js/
        └── mudcm-frontend.js
```

## Features

- Frontend shortcodes for login, registration, dashboard, case submission, case list, and case detail view.
- Secure frontend forms with nonce validation, sanitization, and output escaping.
- Medical cases stored as `medical_case` custom post type linked to submitting user.
- Admin meta boxes for patient details, medical details, files, status, notes, quote, consultation date/time.
- Admin list columns for patient name, user, status, and date submitted.
- Email notifications for new case submissions and status changes.
- Profile update area for display name, phone, and country.
- Scoped responsive CSS UI (no Bootstrap dependency).

## Installation Steps

1. Copy the plugin folder `medical-user-dashboard-case-manager` into `/wp-content/plugins/`.
2. In WordPress admin, go to **Plugins** and activate **Medical User Dashboard & Case Manager**.
3. On activation the plugin can auto-create pages:
   - Login (`[mud_login]`)
   - Register (`[mud_register]`)
   - User Dashboard (`[mud_dashboard]`)
   - Submit Case (`[mud_case_form]`)
   - My Cases (`[mud_my_cases]`)
   - Case Details (`[mud_case_view]`)
4. If using Elementor, place these shortcodes in any Elementor Shortcode widget.
5. Visit **Medical Cases** in WP admin to manage case entries.

## Shortcodes

- `[mud_login]`
- `[mud_register]`
- `[mud_dashboard]`
- `[mud_case_form]`
- `[mud_my_cases]`
- `[mud_case_view]`

## Routing / URL Notes

- Dashboard buttons use plugin page options to route users correctly.
- Case view uses query parameter `?case_id=<id>` on page with `[mud_case_view]`.
- Access control prevents users from reading other users' cases.

## Testing Checklist

- Activate plugin with no PHP errors.
- Confirm CPT **Medical Cases** exists in admin.
- Register a new user using `[mud_register]` and verify auto-login.
- Login from `[mud_login]` and verify dashboard access.
- Submit case from `[mud_case_form]` including valid files.
- Confirm case appears in `[mud_my_cases]` and `[mud_case_view]`.
- Verify users cannot view another user's case id.
- Update case status/notes/quote/date in admin and verify saves.
- Confirm email to admin/user on submission and status update.
- Validate responsive behavior on mobile/tablet widths.

## Troubleshooting

- **Pages not found**: re-save permalinks in Settings → Permalinks.
- **No emails received**: configure SMTP plugin because some hosts block `wp_mail` by default.
- **File upload rejected**: verify extension is allowed (PDF/JPG/PNG/DOC/DOCX) and each file is <=10MB.
- **Case view empty**: ensure page with `[mud_case_view]` exists and URL includes `case_id`.
- **Styles not visible**: clear cache (site cache/CDN/plugin cache) and hard refresh browser.

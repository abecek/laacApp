# Blade class inventory

Source fingerprint `804f2de44064335d`. Counts are distinct **file and line** pairs. The [view inventory](views.md) lists dynamic sites requiring inspection.

| Utility family | Distinct tokens |
| --- | ---: |
| Accessibility | 2 |
| Borders, radii, focus and elevation | 33 |
| Component classes and runtime hooks | 3 |
| Control and container sizing | 85 |
| Layout and responsive structure | 136 |
| Media and native controls | 4 |
| Motion and interaction | 23 |
| Overflow and scrolling | 7 |
| Palette and gradients | 209 |
| Spacing | 107 |
| Typography and text flow | 55 |

## Repeated control styles

Each public signature groups literal class attributes by element and visual utilities. Outer margins and layout utilities are omitted. Each repeated signature links to its call sites.

| Element | Count | Visual classes | Sources |
| --- | ---: | --- | --- |
| `a` | 10 | `border border-stone-700 hover:border-amber-300 hover:text-amber-300 p-3 rounded` | [dashboard:119](../../resources/views/themes/main/pages/account/dashboard.blade.php#L119), [dashboard:125](../../resources/views/themes/main/pages/account/dashboard.blade.php#L125), [dashboard:131](../../resources/views/themes/main/pages/account/dashboard.blade.php#L131), [dashboard:137](../../resources/views/themes/main/pages/account/dashboard.blade.php#L137), [right-sidebar:57](../../resources/views/themes/main/partials/right-sidebar.blade.php#L57), [right-sidebar:63](../../resources/views/themes/main/partials/right-sidebar.blade.php#L63), [right-sidebar:72](../../resources/views/themes/main/partials/right-sidebar.blade.php#L72), [right-sidebar:98](../../resources/views/themes/main/partials/right-sidebar.blade.php#L98), [right-sidebar:105](../../resources/views/themes/main/partials/right-sidebar.blade.php#L105), [right-sidebar:112](../../resources/views/themes/main/partials/right-sidebar.blade.php#L112) |
| `a` | 10 | `font-medium hover:text-amber-200 text-amber-300 text-sm transition` | [agreement-acceptance-form:134](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L134), [create-character-form:9](../../resources/views/livewire/public/account/create-character-form.blade.php#L9), [create-character-form:161](../../resources/views/livewire/public/account/create-character-form.blade.php#L161), [delete-character-form:53](../../resources/views/livewire/public/account/delete-character-form.blade.php#L53), [email-change-form:99](../../resources/views/livewire/public/account/email-change-form.blade.php#L99), [profile-form:108](../../resources/views/livewire/public/account/profile-form.blade.php#L108), [password-change-form:76](../../resources/views/livewire/public/auth/password-change-form.blade.php#L76), [recovery-key-email-change-form:67](../../resources/views/livewire/public/auth/recovery-key-email-change-form.blade.php#L67), [forgot-password:58](../../resources/views/themes/main/pages/auth/forgot-password.blade.php#L58), [back-link:6](../../resources/views/themes/main/partials/content/back-link.blade.php#L6) |
| `a` | 6 | `hover:text-amber-300` | [character-highscores:75](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L75), [account-houses:21](../../resources/views/livewire/public/game-house/account-houses.blade.php#L21), [game-account-summary:92](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L92), [game-account-summary:137](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L137), [footer:8](../../resources/views/themes/main/partials/footer.blade.php#L8), [navigation-links:5](../../resources/views/themes/main/partials/navigation-links.blade.php#L5) |
| `a` | 5 | `font-semibold hover:text-amber-100 text-amber-200 wrap-anywhere` | [invitation-target:5](../../resources/views/components/guild/invitation-target.blade.php#L5), [invitation-target:14](../../resources/views/components/guild/invitation-target.blade.php#L14), [account-guilds:10](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L10), [guild-recruitment:76](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L76), [account-house-bids:23](../../resources/views/livewire/public/game-house/account-house-bids.blade.php#L23) |
| `a` | 5 | `hover:text-amber-100 text-amber-200` | [profile:106](../../resources/views/components/character/profile.blade.php#L106), [guild-profile:34](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L34), [guild-profile:60](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L60), [guild-profile:96](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L96), [show:21](../../resources/views/themes/main/pages/characters/show.blade.php#L21) |
| `a` | 5 | `hover:text-amber-200 text-amber-300 underline` | [login-form:82](../../resources/views/livewire/public/auth/login-form.blade.php#L82), [login-form:119](../../resources/views/livewire/public/auth/login-form.blade.php#L119), [login-form:127](../../resources/views/livewire/public/auth/login-form.blade.php#L127), [register:9](../../resources/views/themes/main/pages/auth/register.blade.php#L9), [register:16](../../resources/views/themes/main/pages/auth/register.blade.php#L16) |
| `a` | 4 | `font-semibold hover:text-amber-100 text-amber-200` | [recruitment-closure:9](../../resources/views/components/guild/recruitment-closure.blade.php#L9), [profile:14](../../resources/views/components/house/profile.blade.php#L14), [profile:17](../../resources/views/components/house/profile.blade.php#L17), [account-houses:18](../../resources/views/livewire/public/game-house/account-houses.blade.php#L18) |
| `a` | 3 | `border border-amber-400 font-semibold hover:bg-amber-400 hover:text-stone-950 px-4 py-2 rounded text-amber-300 text-sm transition` | [email-verification-invalid:12](../../resources/views/themes/main/pages/auth/email-verification-invalid.blade.php#L12), [email-verified:15](../../resources/views/themes/main/pages/auth/email-verified.blade.php#L15), [link-unavailable:17](../../resources/views/themes/main/pages/support/link-unavailable.blade.php#L17) |
| `a` | 3 | `border border-stone-700 hover:border-amber-300 hover:text-amber-300 p-3 rounded text-stone-300` | [security:36](../../resources/views/themes/main/pages/account/security.blade.php#L36), [security:44](../../resources/views/themes/main/pages/account/security.blade.php#L44), [security:53](../../resources/views/themes/main/pages/account/security.blade.php#L53) |
| `a` | 3 | `decoration-stone-500 hover:text-amber-300 underline underline-offset-2` | [character-online:50](../../resources/views/livewire/public/game-character/character-online.blade.php#L50), [death-cause:23](../../resources/views/themes/main/partials/characters/death-cause.blade.php#L23), [death-history:44](../../resources/views/themes/main/partials/characters/death-history.blade.php#L44) |
| `a` | 3 | `font-medium hover:text-amber-200 min-h-11 text-amber-300 text-sm transition` | [create-guild-form:37](../../resources/views/livewire/public/game-guild/create-guild-form.blade.php#L37), [guild-management:84](../../resources/views/livewire/public/game-guild/guild-management.blade.php#L84), [guild-recruitment:170](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L170) |
| `a` | 2 | `bg-stone-900/70 border border-stone-700 font-semibold hover:border-amber-300 hover:text-amber-200 px-4 py-2 rounded text-sm text-stone-100 transition` | [account-support-ticket-thread:40](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L40), [show:26](../../resources/views/themes/main/pages/support/show.blade.php#L26) |
| `a` | 2 | `bg-stone-950/80 border border-stone-700 hover:border-amber-300 rounded transition` | [account-support-ticket-thread:116](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L116), [guest-support-ticket-thread:71](../../resources/views/livewire/public/support/guest-support-ticket-thread.blade.php#L71) |
| `a` | 2 | `hover:text-amber-300 transition` | [homepage-news-list:22](../../resources/views/livewire/public/content/homepage-news-list.blade.php#L22), [post-card:10](../../resources/views/themes/main/partials/content/post-card.blade.php#L10) |
| `a` | 2 | `hover:text-red-50 text-red-100 underline` | [login-form:25](../../resources/views/livewire/public/auth/login-form.blade.php#L25), [forgot-password:26](../../resources/views/themes/main/pages/auth/forgot-password.blade.php#L26) |
| `button` | 15 | `bg-amber-400 border border-amber-400 disabled:cursor-not-allowed disabled:opacity-60 font-semibold hover:bg-amber-300 px-4 py-2 rounded text-sm text-stone-950 transition` | [agreement-acceptance-form:141](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L141), [email-change-form:105](../../resources/views/livewire/public/account/email-change-form.blade.php#L105), [pending-game-account-activation-form:42](../../resources/views/livewire/public/account/pending-game-account-activation-form.blade.php#L42), [profile-form:116](../../resources/views/livewire/public/account/profile-form.blade.php#L116), [email-verification-resend-form:38](../../resources/views/livewire/public/auth/email-verification-resend-form.blade.php#L38), [login-form:66](../../resources/views/livewire/public/auth/login-form.blade.php#L66), [login-form:138](../../resources/views/livewire/public/auth/login-form.blade.php#L138), [login-form:238](../../resources/views/livewire/public/auth/login-form.blade.php#L238), [password-change-form:84](../../resources/views/livewire/public/auth/password-change-form.blade.php#L84), [recovery-key-email-change-form:72](../../resources/views/livewire/public/auth/recovery-key-email-change-form.blade.php#L72), [registration-form:293](../../resources/views/livewire/public/auth/registration-form.blade.php#L293), [account-support-ticket-thread:161](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L161), [account-support-ticket-thread:265](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L265), [guest-support-ticket-thread:123](../../resources/views/livewire/public/support/guest-support-ticket-thread.blade.php#L123), [support-ticket-form:254](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L254) |
| `button` | 6 | `bg-amber-400 border border-amber-400 font-semibold hover:bg-amber-300 px-4 py-2 rounded text-sm text-stone-950 transition` | [confirm:53](../../resources/views/themes/main/pages/account/password/confirm.blade.php#L53), [email-change-confirm:34](../../resources/views/themes/main/pages/auth/email-change-confirm.blade.php#L34), [email-verification-confirm:49](../../resources/views/themes/main/pages/auth/email-verification-confirm.blade.php#L49), [forgot-password:63](../../resources/views/themes/main/pages/auth/forgot-password.blade.php#L63), [reconstruct-account:65](../../resources/views/themes/main/pages/auth/reconstruct-account.blade.php#L65), [reset-password:56](../../resources/views/themes/main/pages/auth/reset-password.blade.php#L56) |
| `button` | 4 | `font-semibold hover:text-amber-200 text-sm text-stone-400 transition` | [agreement-acceptance-form:172](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L172), [agreement-preference-form:143](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L143), [login-form:173](../../resources/views/livewire/public/auth/login-form.blade.php#L173), [registration-form:330](../../resources/views/livewire/public/auth/registration-form.blade.php#L330) |
| `button` | 3 | `border border-amber-500/70 font-semibold hover:border-amber-300 hover:text-amber-100 px-3 py-1 rounded text-amber-200 text-sm transition` | [agreement-acceptance-form:56](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L56), [agreement-preference-form:38](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L38), [registration-form:218](../../resources/views/livewire/public/auth/registration-form.blade.php#L218) |
| `button` | 3 | `border border-stone-600 font-semibold hover:border-amber-300 hover:text-amber-100 px-3 py-1 rounded text-sm text-stone-200 transition` | [agreement-acceptance-form:108](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L108), [agreement-preference-form:91](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L91), [registration-form:265](../../resources/views/livewire/public/auth/registration-form.blade.php#L265) |
| `button` | 3 | `focus-visible:outline-2 focus-visible:outline-amber-300 hover:bg-stone-800 rounded size-11 text-stone-300` | [confirmation-dialog:14](../../resources/views/components/forms/confirmation-dialog.blade.php#L14), [guild-application-form:39](../../resources/views/livewire/public/game-guild/guild-application-form.blade.php#L39), [war-declaration-dialog:14](../../resources/views/livewire/public/game-guild/war-declaration-dialog.blade.php#L14) |
| `button` | 2 | `bg-amber-400 font-semibold px-4 py-2 rounded text-sm text-stone-950` | [public-two-factor-manager:59](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L59), [two-factor-recovery-form:18](../../resources/views/livewire/public/auth/two-factor-recovery-form.blade.php#L18) |
| `button` | 2 | `bg-stone-950/30 border border-stone-700 cursor-not-allowed font-semibold min-h-11 px-4 py-2 rounded text-sm text-stone-500` | [account-guilds:51](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L51), [game-account-summary:265](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L265) |
| `button` | 2 | `border border-stone-600 font-semibold hover:border-stone-400 px-4 py-2 rounded text-sm text-stone-200` | [security-recovery-key-form:178](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L178), [security-recovery-key-form:240](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L240) |
| `button` | 2 | `font-semibold hover:text-red-200 text-red-300 text-xs transition` | [account-support-ticket-thread:233](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L233), [support-ticket-form:212](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L212) |
| `dialog` | 7 | `backdrop:bg-black/75 bg-stone-900 border border-amber-700/50 max-h-[90dvh] max-w-lg p-5 rounded-xl shadow-xl sm:p-6 text-stone-100 w-[calc(100%_-_2rem)]` | [character-image-form:13](../../resources/views/livewire/public/account/character-image-form.blade.php#L13), [guild-admission-form:5](../../resources/views/livewire/public/game-guild/guild-admission-form.blade.php#L5), [guild-application-form:30](../../resources/views/livewire/public/game-guild/guild-application-form.blade.php#L30), [guild-invitation-form:11](../../resources/views/livewire/public/game-guild/guild-invitation-form.blade.php#L11), [guild-lifecycle-form:37](../../resources/views/livewire/public/game-guild/guild-lifecycle-form.blade.php#L37), [guild-member-change-form:5](../../resources/views/livewire/public/game-guild/guild-member-change-form.blade.php#L5), [guild-recruitment:143](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L143) |
| `input` | 30 | `bg-stone-950 border border-stone-700 focus:border-amber-300 outline-none px-3 py-2 rounded text-stone-100 transition w-full` | [searchable-option-picker:31](../../resources/views/components/forms/searchable-option-picker.blade.php#L31), [email-change-form:58](../../resources/views/livewire/public/account/email-change-form.blade.php#L58), [email-change-form:71](../../resources/views/livewire/public/account/email-change-form.blade.php#L71), [email-change-form:84](../../resources/views/livewire/public/account/email-change-form.blade.php#L84), [pending-game-account-activation-form:30](../../resources/views/livewire/public/account/pending-game-account-activation-form.blade.php#L30), [profile-form:94](../../resources/views/livewire/public/account/profile-form.blade.php#L94), [email-verification-resend-form:23](../../resources/views/livewire/public/auth/email-verification-resend-form.blade.php#L23), [login-form:52](../../resources/views/livewire/public/auth/login-form.blade.php#L52), [login-form:92](../../resources/views/livewire/public/auth/login-form.blade.php#L92), [login-form:106](../../resources/views/livewire/public/auth/login-form.blade.php#L106), [password-change-form:29](../../resources/views/livewire/public/auth/password-change-form.blade.php#L29), [password-change-form:44](../../resources/views/livewire/public/auth/password-change-form.blade.php#L44), [password-change-form:58](../../resources/views/livewire/public/auth/password-change-form.blade.php#L58), [recovery-key-email-change-form:39](../../resources/views/livewire/public/auth/recovery-key-email-change-form.blade.php#L39), [recovery-key-email-change-form:53](../../resources/views/livewire/public/auth/recovery-key-email-change-form.blade.php#L53), [registration-form:64](../../resources/views/livewire/public/auth/registration-form.blade.php#L64), [registration-form:80](../../resources/views/livewire/public/auth/registration-form.blade.php#L80), [registration-form:96](../../resources/views/livewire/public/auth/registration-form.blade.php#L96), [registration-form:110](../../resources/views/livewire/public/auth/registration-form.blade.php#L110), [registration-form:175](../../resources/views/livewire/public/auth/registration-form.blade.php#L175), [support-ticket-form:90](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L90), [support-ticket-form:127](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L127), [support-ticket-form:143](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L143), [support-ticket-form:159](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L159), [email-verification-confirm:35](../../resources/views/themes/main/pages/auth/email-verification-confirm.blade.php#L35), [forgot-password:41](../../resources/views/themes/main/pages/auth/forgot-password.blade.php#L41), [reconstruct-account:41](../../resources/views/themes/main/pages/auth/reconstruct-account.blade.php#L41), [reconstruct-account:55](../../resources/views/themes/main/pages/auth/reconstruct-account.blade.php#L55), [reset-password:32](../../resources/views/themes/main/pages/auth/reset-password.blade.php#L32), [reset-password:46](../../resources/views/themes/main/pages/auth/reset-password.blade.php#L46) |
| `input` | 8 | `bg-stone-950 border border-stone-600 min-h-11 p-3 rounded w-full` | [description-fields:7](../../resources/views/components/guild/description-fields.blade.php#L7), [invitation-fields:23](../../resources/views/components/guild/invitation-fields.blade.php#L23), [create-guild-form:11](../../resources/views/livewire/public/game-guild/create-guild-form.blade.php#L11), [guild-lifecycle-form:68](../../resources/views/livewire/public/game-guild/guild-lifecycle-form.blade.php#L68), [guild-lifecycle-form:74](../../resources/views/livewire/public/game-guild/guild-lifecycle-form.blade.php#L74), [guild-management:17](../../resources/views/livewire/public/game-guild/guild-management.blade.php#L17), [guild-management:66](../../resources/views/livewire/public/game-guild/guild-management.blade.php#L66), [guild-recruitment:24](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L24) |
| `input` | 5 | `bg-stone-950 border border-stone-600 min-h-11 px-3 rounded w-full` | [house-auction-panel:38](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L38), [house-auction-panel:88](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L88), [house-auction-panel:93](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L93), [house-auction-panel:107](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L107), [house-auction-panel:112](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L112) |
| `input` | 4 | `bg-stone-950 border border-stone-700 px-3 py-2 rounded w-full` | [public-two-factor-manager:32](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L32), [public-two-factor-manager:54](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L54), [public-two-factor-manager:74](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L74), [public-two-factor-manager:80](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L80) |
| `input` | 3 | `accent-amber-400 size-4` | [create-character-form:55](../../resources/views/livewire/public/account/create-character-form.blade.php#L55), [create-character-form:88](../../resources/views/livewire/public/account/create-character-form.blade.php#L88), [guild-management:69](../../resources/views/livewire/public/game-guild/guild-management.blade.php#L69) |
| `input` | 3 | `bg-stone-950 border-stone-600 focus:ring-amber-300 rounded text-amber-400` | [agreement-acceptance-form:119](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L119), [login-form:214](../../resources/views/livewire/public/auth/login-form.blade.php#L214), [registration-form:276](../../resources/views/livewire/public/auth/registration-form.blade.php#L276) |
| `input` | 3 | `size-5` | [guild-lifecycle-form:78](../../resources/views/livewire/public/game-guild/guild-lifecycle-form.blade.php#L78), [guild-member-change-form:33](../../resources/views/livewire/public/game-guild/guild-member-change-form.blade.php#L33), [house-auction-panel:116](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L116) |
| `input` | 2 | `bg-stone-950 border border-stone-600 p-3 rounded w-full` | [guild-catalog:5](../../resources/views/livewire/public/game-guild/guild-catalog.blade.php#L5), [character-rename:36](../../resources/views/themes/main/pages/account/character-rename.blade.php#L36) |
| `input` | 2 | `bg-stone-950 border-stone-600 disabled:cursor-not-allowed disabled:opacity-50 focus:ring-amber-300 rounded text-amber-400` | [agreement-acceptance-form:67](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L67), [registration-form:229](../../resources/views/livewire/public/auth/registration-form.blade.php#L229) |
| `input` | 2 | `file:bg-amber-400 file:border-0 file:cursor-pointer file:font-semibold file:px-4 file:py-2 file:rounded file:text-stone-950 hover:file:bg-amber-300 text-sm text-stone-200 w-full` | [account-support-ticket-thread:200](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L200), [support-ticket-form:179](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L179) |
| `select` | 15 | `bg-stone-950 border border-stone-600 min-h-11 p-3 rounded w-full` | [invitation-fields:5](../../resources/views/components/guild/invitation-fields.blade.php#L5), [guild-admission-form:19](../../resources/views/livewire/public/game-guild/guild-admission-form.blade.php#L19), [guild-application-form:47](../../resources/views/livewire/public/game-guild/guild-application-form.blade.php#L47), [guild-lifecycle-form:51](../../resources/views/livewire/public/game-guild/guild-lifecycle-form.blade.php#L51), [guild-management:39](../../resources/views/livewire/public/game-guild/guild-management.blade.php#L39), [guild-management:50](../../resources/views/livewire/public/game-guild/guild-management.blade.php#L50), [guild-management:58](../../resources/views/livewire/public/game-guild/guild-management.blade.php#L58), [guild-member-change-form:23](../../resources/views/livewire/public/game-guild/guild-member-change-form.blade.php#L23), [guild-recruitment:28](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L28), [guild-recruitment:38](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L38), [guild-recruitment:46](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L46), [guild-recruitment:55](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L55), [guild-recruitment:152](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L152), [war-declaration-dialog:92](../../resources/views/livewire/public/game-guild/war-declaration-dialog.blade.php#L92), [war-declaration-dialog:100](../../resources/views/livewire/public/game-guild/war-declaration-dialog.blade.php#L100) |
| `select` | 4 | `bg-stone-950 border border-stone-600 px-3 py-2 rounded text-stone-100 w-full` | [character-highscores:20](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L20), [character-highscores:34](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L34), [character-highscores:50](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L50), [character-search:43](../../resources/views/livewire/public/game-character/character-search.blade.php#L43) |
| `select` | 3 | `bg-stone-950 border border-stone-600 min-h-11 p-2 rounded` | [guild-catalog:9](../../resources/views/livewire/public/game-guild/guild-catalog.blade.php#L9), [guild-members:12](../../resources/views/livewire/public/game-guild/guild-members.blade.php#L12), [guild-profile:78](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L78) |
| `select` | 3 | `bg-stone-950 border border-stone-600 min-h-11 px-3 rounded text-stone-100 w-full` | [house-catalog:9](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L9), [house-catalog:16](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L16), [house-catalog:23](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L23) |
| `select` | 3 | `bg-stone-950 border border-stone-700 focus:border-amber-300 outline-none px-3 py-2 rounded text-stone-100 transition w-full` | [profile-form:55](../../resources/views/livewire/public/account/profile-form.blade.php#L55), [registration-form:136](../../resources/views/livewire/public/auth/registration-form.blade.php#L136), [support-ticket-form:50](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L50) |
| `select` | 2 | `bg-stone-950 border border-stone-600 disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-amber-300 min-h-11 px-3 rounded text-stone-100 w-full` | [house-catalog:53](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L53), [house-catalog:65](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L65) |
| `select` | 2 | `bg-stone-950 border border-stone-600 min-h-11 px-3 rounded w-full` | [house-auction-panel:31](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L31), [house-auction-panel:99](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L99) |
| `select` | 2 | `bg-stone-950 border border-stone-700 focus:border-amber-300 max-w-full outline-none px-3 py-2 rounded text-stone-100 transition w-full` | [profile-form:74](../../resources/views/livewire/public/account/profile-form.blade.php#L74), [registration-form:155](../../resources/views/livewire/public/auth/registration-form.blade.php#L155) |
| `summary` | 2 | `cursor-pointer focus-visible:outline-2 focus-visible:outline-amber-400 hover:bg-stone-800 hover:text-amber-200 rounded size-11 text-stone-400 transition` | [guild-members:41](../../resources/views/livewire/public/game-guild/guild-members.blade.php#L41), [game-account-summary:151](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L151) |
| `summary` | 2 | `font-semibold min-h-11 px-3 py-2.5 text-stone-200` | [mobile-navigation:27](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L27), [mobile-navigation:34](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L34) |
| `table` | 4 | `divide-stone-700 divide-y min-w-full text-left text-sm` | [character-highscores:61](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L61), [character-online:37](../../resources/views/livewire/public/game-character/character-online.blade.php#L37), [guild-war-profile:9](../../resources/views/livewire/public/game-guild/guild-war-profile.blade.php#L9), [death-history:25](../../resources/views/themes/main/partials/characters/death-history.blade.php#L25) |
| `table` | 3 | `min-w-full text-left text-sm w-full` | [security:73](../../resources/views/themes/main/pages/account/security.blade.php#L73), [security:110](../../resources/views/themes/main/pages/account/security.blade.php#L110), [security:161](../../resources/views/themes/main/pages/account/security.blade.php#L161) |
| `table` | 3 | `text-left text-sm w-full` | [guild-members:17](../../resources/views/livewire/public/game-guild/guild-members.blade.php#L17), [guild-profile:84](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L84), [game-account-summary:63](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L63) |
| `table` | 2 | `text-left text-sm text-stone-300 w-full` | [house-catalog:76](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L76), [bid-history:7](../../resources/views/themes/main/partials/houses/bid-history.blade.php#L7) |
| `textarea` | 3 | `bg-stone-950 border border-stone-600 p-3 rounded w-full` | [description-fields:17](../../resources/views/components/guild/description-fields.blade.php#L17), [invitation-fields:29](../../resources/views/components/guild/invitation-fields.blade.php#L29), [guild-application-form:57](../../resources/views/livewire/public/game-guild/guild-application-form.blade.php#L57) |
| `textarea` | 3 | `bg-stone-950 border border-stone-700 focus:border-amber-300 min-h-32 outline-none px-3 py-2 rounded text-stone-100 transition w-full` | [account-support-ticket-thread:151](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L151), [account-support-ticket-thread:184](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L184), [guest-support-ticket-thread:106](../../resources/views/livewire/public/support/guest-support-ticket-thread.blade.php#L106) |

## Accessibility

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `@min-[27rem]:not-sr-only` | 1 | 1 | [downloads:6](../../resources/views/themes/main/partials/content/downloads.blade.php#L6) |
| `sr-only` | 10 | 5 | [guild-members:22](../../resources/views/livewire/public/game-guild/guild-members.blade.php#L22), [game-account-summary:82](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L82) |

## Borders, radii, focus and elevation

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `backdrop-blur` | 1 | 1 | [sticky-topbar:2](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L2) |
| `backdrop-blur-[1px]` | 1 | 1 | [list-loading:4](../../resources/views/themes/main/partials/content/list-loading.blade.php#L4) |
| `border` | 497 | 121 | [profile:6](../../resources/views/components/character/profile.blade.php#L6), [confirmation-dialog:7](../../resources/views/components/forms/confirmation-dialog.blade.php#L7) |
| `border-b` | 51 | 15 | [war-card:6](../../resources/views/components/guild/war-card.blade.php#L6), [agreement-acceptance-form:161](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L161) |
| `border-dashed` | 2 | 2 | [human-challenge:23](../../resources/views/components/human-challenge.blade.php#L23), [guild-war-list:22](../../resources/views/livewire/public/game-guild/guild-war-list.blade.php#L22) |
| `border-l` | 2 | 2 | [online-chart:16](../../resources/views/themes/main/partials/characters/online-chart.blade.php#L16), [topbar-links:17](../../resources/views/themes/main/partials/topbar-links.blade.php#L17) |
| `border-s` | 1 | 1 | [navigation-links:9](../../resources/views/themes/main/partials/navigation-links.blade.php#L9) |
| `border-t` | 15 | 15 | [profile:88](../../resources/views/components/character/profile.blade.php#L88), [war-card:73](../../resources/views/components/guild/war-card.blade.php#L73) |
| `divide-y` | 19 | 14 | [character-highscores:61](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L61), [character-online:37](../../resources/views/livewire/public/game-character/character-online.blade.php#L37) |
| `drop-shadow-sm` | 1 | 1 | [profile:32](../../resources/views/components/character/profile.blade.php#L32) |
| `file:border-0` | 3 | 3 | [image-upload:8](../../resources/views/components/forms/image-upload.blade.php#L8), [account-support-ticket-thread:200](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L200) |
| `file:rounded` | 3 | 3 | [image-upload:8](../../resources/views/components/forms/image-upload.blade.php#L8), [account-support-ticket-thread:200](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L200) |
| `first:border-t-0` | 1 | 1 | [homepage-news-list:18](../../resources/views/livewire/public/content/homepage-news-list.blade.php#L18) |
| `focus-visible:-outline-offset-2` | 1 | 1 | [gallery-viewer:11](../../resources/views/components/gallery-viewer.blade.php#L11) |
| `focus-visible:outline-2` | 32 | 27 | [confirmation-dialog:15](../../resources/views/components/forms/confirmation-dialog.blade.php#L15), [primary-button:5](../../resources/views/components/forms/primary-button.blade.php#L5) |
| `focus-visible:outline-offset-2` | 6 | 6 | [create-character-form:168](../../resources/views/livewire/public/account/create-character-form.blade.php#L168), [back-to-top:6](../../resources/views/themes/main/partials/back-to-top.blade.php#L6) |
| `focus-visible:outline-offset-4` | 1 | 1 | [ban:85](../../resources/views/themes/main/pages/account/ban.blade.php#L85) |
| `focus-within:ring-2` | 2 | 1 | [create-character-form:52](../../resources/views/livewire/public/account/create-character-form.blade.php#L52) |
| `focus:outline-none` | 2 | 1 | [delete-character-form:22](../../resources/views/livewire/public/account/delete-character-form.blade.php#L22) |
| `focus:ring-2` | 3 | 2 | [create-character-form:32](../../resources/views/livewire/public/account/create-character-form.blade.php#L32), [delete-character-form:22](../../resources/views/livewire/public/account/delete-character-form.blade.php#L22) |
| `hover:ring-1` | 1 | 1 | [gallery-sidebar:16](../../resources/views/themes/main/partials/gallery-sidebar.blade.php#L16) |
| `outline-none` | 46 | 20 | [searchable-option-picker:32](../../resources/views/components/forms/searchable-option-picker.blade.php#L32), [gallery-viewer:5](../../resources/views/components/gallery-viewer.blade.php#L5) |
| `ring-1` | 1 | 1 | [gallery-sidebar:10](../../resources/views/themes/main/partials/gallery-sidebar.blade.php#L10) |
| `rounded` | 443 | 110 | [profile:40](../../resources/views/components/character/profile.blade.php#L40), [confirmation-dialog:14](../../resources/views/components/forms/confirmation-dialog.blade.php#L14) |
| `rounded-b` | 1 | 1 | [body-preview:13](../../resources/views/themes/main/partials/content/body-preview.blade.php#L13) |
| `rounded-full` | 18 | 11 | [profile:45](../../resources/views/components/character/profile.blade.php#L45), [recruitment-mode:22](../../resources/views/components/guild/recruitment-mode.blade.php#L22) |
| `rounded-lg` | 62 | 35 | [profile:6](../../resources/views/components/character/profile.blade.php#L6), [image-upload:21](../../resources/views/components/forms/image-upload.blade.php#L21) |
| `rounded-md` | 5 | 3 | [gallery-viewer:19](../../resources/views/components/gallery-viewer.blade.php#L19), [downloads:51](../../resources/views/themes/main/partials/content/downloads.blade.php#L51) |
| `rounded-xl` | 11 | 10 | [confirmation-dialog:7](../../resources/views/components/forms/confirmation-dialog.blade.php#L7), [character-image-form:13](../../resources/views/livewire/public/account/character-image-form.blade.php#L13) |
| `shadow-inner` | 5 | 3 | [create-character-form:31](../../resources/views/livewire/public/account/create-character-form.blade.php#L31), [right-sidebar:9](../../resources/views/themes/main/partials/right-sidebar.blade.php#L9) |
| `shadow-lg` | 13 | 12 | [recruitment-mode:29](../../resources/views/components/guild/recruitment-mode.blade.php#L29), [war-status:17](../../resources/views/components/guild/war-status.blade.php#L17) |
| `shadow-sm` | 2 | 2 | [create-character-form:167](../../resources/views/livewire/public/account/create-character-form.blade.php#L167), [gallery-step-buttons:5](../../resources/views/themes/main/partials/gallery-step-buttons.blade.php#L5) |
| `shadow-xl` | 21 | 20 | [confirmation-dialog:7](../../resources/views/components/forms/confirmation-dialog.blade.php#L7), [searchable-option-picker:47](../../resources/views/components/forms/searchable-option-picker.blade.php#L47) |

## Component classes and runtime hooks

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `group` | 3 | 3 | [searchable-option-picker:27](../../resources/views/components/forms/searchable-option-picker.blade.php#L27), [index:12](../../resources/views/themes/main/pages/gallery/index.blade.php#L12) |
| `group/menu` | 1 | 1 | [mobile-navigation:1](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L1) |
| `laac-rich-content` | 7 | 3 | [body-preview:6](../../resources/views/themes/main/partials/content/body-preview.blade.php#L6), [body:11](../../resources/views/themes/main/partials/content/body.blade.php#L11) |

## Control and container sizing

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `@md:w-14` | 1 | 1 | [game-account-summary:69](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L69) |
| `@md:w-16` | 1 | 1 | [game-account-summary:68](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L68) |
| `@md:w-[24%]` | 1 | 1 | [game-account-summary:67](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L67) |
| `@md:w-[28%]` | 1 | 1 | [game-account-summary:65](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L65) |
| `@min-[27rem]:w-1/2` | 1 | 1 | [downloads:22](../../resources/views/themes/main/partials/content/downloads.blade.php#L22) |
| `@sm:size-16` | 1 | 1 | [profile:20](../../resources/views/components/character/profile.blade.php#L20) |
| `@sm:size-9` | 1 | 1 | [profile:25](../../resources/views/components/character/profile.blade.php#L25) |
| `@sm:w-auto` | 1 | 1 | [ban:85](../../resources/views/themes/main/pages/account/ban.blade.php#L85) |
| `[&_a]:min-h-11` | 1 | 1 | [left-sidebar:13](../../resources/views/themes/main/partials/left-sidebar.blade.php#L13) |
| `basis-32` | 1 | 1 | [guild-catalog:27](../../resources/views/livewire/public/game-guild/guild-catalog.blade.php#L27) |
| `h-16` | 1 | 1 | [body-preview:13](../../resources/views/themes/main/partials/content/body-preview.blade.php#L13) |
| `h-28` | 1 | 1 | [online-chart:16](../../resources/views/themes/main/partials/characters/online-chart.blade.php#L16) |
| `h-32` | 2 | 2 | [account-support-ticket-thread:123](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L123), [guest-support-ticket-thread:78](../../resources/views/livewire/public/support/guest-support-ticket-thread.blade.php#L78) |
| `h-9` | 14 | 2 | [livewire:30](../../resources/views/themes/main/pagination/livewire.blade.php#L30), [simple:19](../../resources/views/themes/main/pagination/simple.blade.php#L19) |
| `h-auto` | 3 | 3 | [album:27](../../resources/views/themes/main/pages/gallery/album.blade.php#L27), [index:17](../../resources/views/themes/main/pages/gallery/index.blade.php#L17) |
| `h-fit` | 1 | 1 | [house-auction-panel:72](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L72) |
| `h-full` | 2 | 2 | [profile:16](../../resources/views/components/character/profile.blade.php#L16), [guild-catalog:22](../../resources/views/livewire/public/game-guild/guild-catalog.blade.php#L22) |
| `lg:min-h-0` | 2 | 1 | [sticky-topbar:22](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L22) |
| `lg:min-h-64` | 1 | 1 | [header:4](../../resources/views/themes/main/partials/header.blade.php#L4) |
| `lg:min-w-0` | 1 | 1 | [support-ticket-form:114](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L114) |
| `lg:w-24` | 3 | 1 | [support-ticket-form:124](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L124) |
| `lg:w-auto` | 1 | 1 | [support-ticket-form:123](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L123) |
| `max-h-32` | 1 | 1 | [account-guilds:16](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L16) |
| `max-h-40` | 2 | 2 | [image-upload:21](../../resources/views/components/forms/image-upload.blade.php#L21), [character-image-form:33](../../resources/views/livewire/public/account/character-image-form.blade.php#L33) |
| `max-h-48` | 2 | 2 | [searchable-option-picker:46](../../resources/views/components/forms/searchable-option-picker.blade.php#L46), [war-declaration-dialog:72](../../resources/views/livewire/public/game-guild/war-declaration-dialog.blade.php#L72) |
| `max-h-64` | 1 | 1 | [login-form:204](../../resources/views/livewire/public/auth/login-form.blade.php#L204) |
| `max-h-[60vh]` | 3 | 3 | [agreement-acceptance-form:180](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L180), [agreement-preference-form:151](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L151) |
| `max-h-[85vh]` | 3 | 3 | [agreement-acceptance-form:160](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L160), [agreement-preference-form:129](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L129) |
| `max-h-[90dvh]` | 10 | 10 | [confirmation-dialog:6](../../resources/views/components/forms/confirmation-dialog.blade.php#L6), [character-image-form:13](../../resources/views/livewire/public/account/character-image-form.blade.php#L13) |
| `max-h-[90vh]` | 1 | 1 | [login-form:161](../../resources/views/livewire/public/auth/login-form.blade.php#L161) |
| `max-h-[calc(100dvh-5rem)]` | 1 | 1 | [gallery-viewer:19](../../resources/views/components/gallery-viewer.blade.php#L19) |
| `max-h-[calc(100dvh-7rem)]` | 1 | 1 | [mobile-navigation:17](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L17) |
| `max-h-[calc(90vh-5rem)]` | 1 | 1 | [login-form:181](../../resources/views/livewire/public/auth/login-form.blade.php#L181) |
| `max-w-24` | 1 | 1 | [war-card:39](../../resources/views/components/guild/war-card.blade.php#L39) |
| `max-w-2xl` | 6 | 6 | [agreement-acceptance-form:160](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L160), [agreement-preference-form:129](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L129) |
| `max-w-3xl` | 1 | 1 | [header:7](../../resources/views/themes/main/partials/header.blade.php#L7) |
| `max-w-7xl` | 5 | 5 | [app:43](../../resources/views/themes/main/layouts/app.blade.php#L43), [announcement:18](../../resources/views/themes/main/partials/announcement.blade.php#L18) |
| `max-w-[470px]` | 1 | 1 | [house-auction-panel:72](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L72) |
| `max-w-[calc(100dvw-1rem)]` | 1 | 1 | [gallery-viewer:4](../../resources/views/components/gallery-viewer.blade.php#L4) |
| `max-w-[calc(100vw-3rem)]` | 7 | 7 | [recruitment-mode:28](../../resources/views/components/guild/recruitment-mode.blade.php#L28), [war-status:16](../../resources/views/components/guild/war-status.blade.php#L16) |
| `max-w-full` | 10 | 10 | [image-upload:21](../../resources/views/components/forms/image-upload.blade.php#L21), [gallery-viewer:19](../../resources/views/components/gallery-viewer.blade.php#L19) |
| `max-w-lg` | 10 | 9 | [confirmation-dialog:6](../../resources/views/components/forms/confirmation-dialog.blade.php#L6), [character-image-form:13](../../resources/views/livewire/public/account/character-image-form.blade.php#L13) |
| `max-w-prose` | 1 | 1 | [ban:26](../../resources/views/themes/main/pages/account/ban.blade.php#L26) |
| `max-w-sm` | 1 | 1 | [character-search:37](../../resources/views/livewire/public/game-character/character-search.blade.php#L37) |
| `max-w-xl` | 2 | 2 | [war-declaration-dialog:5](../../resources/views/livewire/public/game-guild/war-declaration-dialog.blade.php#L5), [recovery-key-change-report:6](../../resources/views/themes/main/pages/account/recovery-key-change-report.blade.php#L6) |
| `min-h-10` | 1 | 1 | [downloads:51](../../resources/views/themes/main/partials/content/downloads.blade.php#L51) |
| `min-h-11` | 86 | 32 | [image-upload:7](../../resources/views/components/forms/image-upload.blade.php#L7), [primary-button:4](../../resources/views/components/forms/primary-button.blade.php#L4) |
| `min-h-12` | 4 | 1 | [create-character-form:30](../../resources/views/livewire/public/account/create-character-form.blade.php#L30) |
| `min-h-14` | 1 | 1 | [create-guild-form:17](../../resources/views/livewire/public/game-guild/create-guild-form.blade.php#L17) |
| `min-h-32` | 3 | 2 | [account-support-ticket-thread:151](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L151), [guest-support-ticket-thread:106](../../resources/views/livewire/public/support/guest-support-ticket-thread.blade.php#L106) |
| `min-h-40` | 1 | 1 | [support-ticket-form:104](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L104) |
| `min-h-64` | 2 | 2 | [house-auction-panel:76](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L76), [header:5](../../resources/views/themes/main/partials/header.blade.php#L5) |
| `min-h-[128px]` | 1 | 1 | [profile:64](../../resources/views/components/character/profile.blade.php#L64) |
| `min-h-[150px]` | 1 | 1 | [profile:11](../../resources/views/components/character/profile.blade.php#L11) |
| `min-h-[65px]` | 1 | 1 | [human-challenge:55](../../resources/views/components/human-challenge.blade.php#L55) |
| `min-h-screen` | 2 | 1 | [app:32](../../resources/views/themes/main/layouts/app.blade.php#L32) |
| `min-w-0` | 129 | 56 | [profile:8](../../resources/views/components/character/profile.blade.php#L8), [image-upload:7](../../resources/views/components/forms/image-upload.blade.php#L7) |
| `min-w-11` | 1 | 1 | [character-image-form:26](../../resources/views/livewire/public/account/character-image-form.blade.php#L26) |
| `min-w-36` | 1 | 1 | [sticky-topbar:66](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L66) |
| `min-w-40` | 1 | 1 | [house-catalog:85](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L85) |
| `min-w-48` | 3 | 3 | [guild-members:31](../../resources/views/livewire/public/game-guild/guild-members.blade.php#L31), [bid-history:29](../../resources/views/themes/main/partials/houses/bid-history.blade.php#L29) |
| `min-w-9` | 6 | 2 | [livewire:42](../../resources/views/themes/main/pagination/livewire.blade.php#L42), [simple:31](../../resources/views/themes/main/pagination/simple.blade.php#L31) |
| `min-w-full` | 7 | 5 | [character-highscores:61](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L61), [character-online:37](../../resources/views/livewire/public/game-character/character-online.blade.php#L37) |
| `size-1.5` | 2 | 2 | [profile:56](../../resources/views/components/character/profile.blade.php#L56), [war-card:24](../../resources/views/components/guild/war-card.blade.php#L24) |
| `size-11` | 8 | 8 | [confirmation-dialog:14](../../resources/views/components/forms/confirmation-dialog.blade.php#L14), [guild-application-form:39](../../resources/views/livewire/public/game-guild/guild-application-form.blade.php#L39) |
| `size-12` | 1 | 1 | [profile:19](../../resources/views/components/character/profile.blade.php#L19) |
| `size-16` | 2 | 2 | [avatar:10](../../resources/views/components/guild/avatar.blade.php#L10), [create-character-form:112](../../resources/views/livewire/public/account/create-character-form.blade.php#L112) |
| `size-20` | 1 | 1 | [create-character-form:104](../../resources/views/livewire/public/account/create-character-form.blade.php#L104) |
| `size-32` | 1 | 1 | [avatar:3](../../resources/views/components/guild/avatar.blade.php#L3) |
| `size-4` | 7 | 6 | [profile:79](../../resources/views/components/character/profile.blade.php#L79), [create-character-form:55](../../resources/views/livewire/public/account/create-character-form.blade.php#L55) |
| `size-5` | 15 | 13 | [status-message:15](../../resources/views/components/forms/status-message.blade.php#L15), [war-card:10](../../resources/views/components/guild/war-card.blade.php#L10) |
| `size-6` | 2 | 2 | [recruitment-mode:22](../../resources/views/components/guild/recruitment-mode.blade.php#L22), [ban:16](../../resources/views/themes/main/pages/account/ban.blade.php#L16) |
| `size-7` | 4 | 2 | [profile:25](../../resources/views/components/character/profile.blade.php#L25), [create-character-form:17](../../resources/views/livewire/public/account/create-character-form.blade.php#L17) |
| `size-9` | 1 | 1 | [create-character-form:114](../../resources/views/livewire/public/account/create-character-form.blade.php#L114) |
| `size-full` | 2 | 2 | [profile:23](../../resources/views/components/character/profile.blade.php#L23), [avatar:8](../../resources/views/components/guild/avatar.blade.php#L8) |
| `sm:max-w-none` | 1 | 1 | [war-card:39](../../resources/views/components/guild/war-card.blade.php#L39) |
| `w-12` | 2 | 1 | [game-account-summary:68](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L68) |
| `w-44` | 1 | 1 | [game-account-summary:164](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L164) |
| `w-56` | 1 | 1 | [guild-profile:140](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L140) |
| `w-64` | 4 | 4 | [recruitment-mode:28](../../resources/views/components/guild/recruitment-mode.blade.php#L28), [rent-protection-tooltip:16](../../resources/views/components/house/rent-protection-tooltip.blade.php#L16) |
| `w-72` | 3 | 3 | [war-status:16](../../resources/views/components/guild/war-status.blade.php#L16), [account-guilds:56](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L56) |
| `w-[35%]` | 1 | 1 | [game-account-summary:65](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L65) |
| `w-[calc(100%_-_2rem)]` | 10 | 10 | [confirmation-dialog:6](../../resources/views/components/forms/confirmation-dialog.blade.php#L6), [character-image-form:13](../../resources/views/livewire/public/account/character-image-form.blade.php#L13) |
| `w-fit` | 2 | 2 | [gallery-viewer:4](../../resources/views/components/gallery-viewer.blade.php#L4), [downloads:29](../../resources/views/themes/main/partials/content/downloads.blade.php#L29) |
| `w-full` | 145 | 61 | [profile:16](../../resources/views/components/character/profile.blade.php#L16), [image-upload:7](../../resources/views/components/forms/image-upload.blade.php#L7) |

## Layout and responsive structure

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `-order-1` | 1 | 1 | [app:38](../../resources/views/themes/main/layouts/app.blade.php#L38) |
| `-order-2` | 1 | 1 | [app:35](../../resources/views/themes/main/layouts/app.blade.php#L35) |
| `@container` | 7 | 7 | [create-character-form:1](../../resources/views/livewire/public/account/create-character-form.blade.php#L1), [house-catalog:1](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L1) |
| `@lg:flex-row` | 1 | 1 | [house-catalog:44](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L44) |
| `@lg:grid-cols-3` | 1 | 1 | [profile:88](../../resources/views/components/character/profile.blade.php#L88) |
| `@lg:grid-cols-4` | 1 | 1 | [profile:126](../../resources/views/components/character/profile.blade.php#L126) |
| `@lg:items-center` | 1 | 1 | [death-history:11](../../resources/views/themes/main/partials/characters/death-history.blade.php#L11) |
| `@lg:items-end` | 1 | 1 | [house-catalog:44](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L44) |
| `@lg:justify-between` | 1 | 1 | [house-catalog:44](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L44) |
| `@md:col-span-1` | 1 | 1 | [profile:65](../../resources/views/components/character/profile.blade.php#L65) |
| `@md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]` | 1 | 1 | [profile:9](../../resources/views/components/character/profile.blade.php#L9) |
| `@md:hidden` | 1 | 1 | [game-account-summary:101](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L101) |
| `@md:table-cell` | 2 | 1 | [game-account-summary:75](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L75) |
| `@md:table-column` | 1 | 1 | [game-account-summary:67](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L67) |
| `@min-[27rem]:table` | 1 | 1 | [downloads:5](../../resources/views/themes/main/partials/content/downloads.blade.php#L5) |
| `@min-[27rem]:table-header-group` | 1 | 1 | [downloads:6](../../resources/views/themes/main/partials/content/downloads.blade.php#L6) |
| `@min-[27rem]:table-row` | 1 | 1 | [downloads:21](../../resources/views/themes/main/partials/content/downloads.blade.php#L21) |
| `@min-[27rem]:table-row-group` | 1 | 1 | [downloads:13](../../resources/views/themes/main/partials/content/downloads.blade.php#L13) |
| `@min-[38rem]:grid-cols-[minmax(0,1fr)_minmax(27rem,2.5fr)]` | 1 | 1 | [downloads-layout:10](../../resources/views/themes/main/partials/content/downloads-layout.blade.php#L10) |
| `@min-[38rem]:grid-cols-[minmax(27rem,2.5fr)_minmax(0,1fr)]` | 1 | 1 | [downloads-layout:8](../../resources/views/themes/main/partials/content/downloads-layout.blade.php#L8) |
| `@sm:col-span-2` | 1 | 1 | [ban:43](../../resources/views/themes/main/pages/account/ban.blade.php#L43) |
| `@sm:flex-row` | 1 | 1 | [ban:13](../../resources/views/themes/main/pages/account/ban.blade.php#L13) |
| `@sm:grid-cols-2` | 1 | 1 | [ban:42](../../resources/views/themes/main/pages/account/ban.blade.php#L42) |
| `@sm:grid-cols-3` | 1 | 1 | [profile:126](../../resources/views/components/character/profile.blade.php#L126) |
| `@sm:justify-end` | 1 | 1 | [ban:80](../../resources/views/themes/main/pages/account/ban.blade.php#L80) |
| `@xl:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]` | 1 | 1 | [create-character-form:64](../../resources/views/livewire/public/account/create-character-form.blade.php#L64) |
| `@xs:grid-cols-2` | 2 | 2 | [profile:88](../../resources/views/components/character/profile.blade.php#L88), [create-character-form:46](../../resources/views/livewire/public/account/create-character-form.blade.php#L46) |
| `[&::-webkit-details-marker]:hidden` | 3 | 3 | [guild-members:45](../../resources/views/livewire/public/game-guild/guild-members.blade.php#L45), [game-account-summary:155](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L155) |
| `[&_a]:inline-flex` | 1 | 1 | [left-sidebar:13](../../resources/views/themes/main/partials/left-sidebar.blade.php#L13) |
| `[&_a]:items-center` | 1 | 1 | [left-sidebar:13](../../resources/views/themes/main/partials/left-sidebar.blade.php#L13) |
| `[image-rendering:pixelated]` | 1 | 1 | [create-character-form:112](../../resources/views/livewire/public/account/create-character-form.blade.php#L112) |
| `[mask-image:radial-gradient(ellipse_at_center,#000_50%,transparent_100%)]` | 1 | 1 | [profile:17](../../resources/views/components/character/profile.blade.php#L17) |
| `[overflow-wrap:anywhere]` | 1 | 1 | [profile-form:27](../../resources/views/livewire/public/account/profile-form.blade.php#L27) |
| `absolute` | 16 | 15 | [profile:16](../../resources/views/components/character/profile.blade.php#L16), [searchable-option-picker:46](../../resources/views/components/forms/searchable-option-picker.blade.php#L46) |
| `align-middle` | 4 | 2 | [rent-status:24](../../resources/views/components/house/rent-status.blade.php#L24), [downloads:22](../../resources/views/themes/main/partials/content/downloads.blade.php#L22) |
| `align-top` | 1 | 1 | [game-account-summary:88](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L88) |
| `block` | 206 | 55 | [profile:110](../../resources/views/components/character/profile.blade.php#L110), [image-upload:4](../../resources/views/components/forms/image-upload.blade.php#L4) |
| `bottom-[calc(1rem+env(safe-area-inset-bottom))]` | 1 | 1 | [back-to-top:4](../../resources/views/themes/main/partials/back-to-top.blade.php#L4) |
| `bottom-full` | 6 | 6 | [recruitment-mode:28](../../resources/views/components/guild/recruitment-mode.blade.php#L28), [rent-protection-tooltip:16](../../resources/views/components/house/rent-protection-tooltip.blade.php#L16) |
| `bottom-px` | 1 | 1 | [body-preview:13](../../resources/views/themes/main/partials/content/body-preview.blade.php#L13) |
| `fixed` | 18 | 17 | [confirmation-dialog:6](../../resources/views/components/forms/confirmation-dialog.blade.php#L6), [agreement-acceptance-form:155](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L155) |
| `flex` | 187 | 74 | [profile:39](../../resources/views/components/character/profile.blade.php#L39), [confirmation-dialog:11](../../resources/views/components/forms/confirmation-dialog.blade.php#L11) |
| `flex-1` | 6 | 4 | [account-guilds:16](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L16), [guild-catalog:3](../../resources/views/livewire/public/game-guild/guild-catalog.blade.php#L3) |
| `flex-col` | 26 | 22 | [war-card:73](../../resources/views/components/guild/war-card.blade.php#L73), [agreement-acceptance-form:47](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L47) |
| `flex-col-reverse` | 10 | 9 | [agreement-acceptance-form:132](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L132), [delete-character-form:51](../../resources/views/livewire/public/account/delete-character-form.blade.php#L51) |
| `flex-wrap` | 65 | 43 | [profile:39](../../resources/views/components/character/profile.blade.php#L39), [confirmation-dialog:19](../../resources/views/components/forms/confirmation-dialog.blade.php#L19) |
| `grid` | 65 | 40 | [profile:8](../../resources/views/components/character/profile.blade.php#L8), [confirmation-dialog:14](../../resources/views/components/forms/confirmation-dialog.blade.php#L14) |
| `grid-cols-1` | 2 | 2 | [profile:8](../../resources/views/components/character/profile.blade.php#L8), [app:43](../../resources/views/themes/main/layouts/app.blade.php#L43) |
| `grid-cols-2` | 5 | 5 | [profile:126](../../resources/views/components/character/profile.blade.php#L126), [profile:25](../../resources/views/components/house/profile.blade.php#L25) |
| `grid-cols-3` | 1 | 1 | [support-ticket-form:123](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L123) |
| `grid-cols-[auto_minmax(0,1fr)]` | 1 | 1 | [profile:11](../../resources/views/components/character/profile.blade.php#L11) |
| `grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]` | 1 | 1 | [war-card:34](../../resources/views/components/guild/war-card.blade.php#L34) |
| `grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,2fr)]` | 1 | 1 | [death-history:10](../../resources/views/themes/main/partials/characters/death-history.blade.php#L10) |
| `group-focus-within:block` | 1 | 1 | [searchable-option-picker:47](../../resources/views/components/forms/searchable-option-picker.blade.php#L47) |
| `group-open/menu:block` | 1 | 1 | [mobile-navigation:10](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L10) |
| `group-open/menu:hidden` | 1 | 1 | [mobile-navigation:6](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L6) |
| `hidden` | 12 | 8 | [searchable-option-picker:46](../../resources/views/components/forms/searchable-option-picker.blade.php#L46), [app:49](../../resources/views/themes/main/layouts/app.blade.php#L49) |
| `inline` | 6 | 1 | [guild-catalog:28](../../resources/views/livewire/public/game-guild/guild-catalog.blade.php#L28) |
| `inline-block` | 4 | 4 | [war-card:10](../../resources/views/components/guild/war-card.blade.php#L10), [security-recovery-key-form:135](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L135) |
| `inline-flex` | 56 | 32 | [profile:52](../../resources/views/components/character/profile.blade.php#L52), [primary-button:4](../../resources/views/components/forms/primary-button.blade.php#L4) |
| `inset-0` | 18 | 17 | [profile:16](../../resources/views/components/character/profile.blade.php#L16), [confirmation-dialog:6](../../resources/views/components/forms/confirmation-dialog.blade.php#L6) |
| `inset-x-0` | 1 | 1 | [mobile-navigation:17](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L17) |
| `inset-x-px` | 1 | 1 | [body-preview:13](../../resources/views/themes/main/partials/content/body-preview.blade.php#L13) |
| `isolate` | 1 | 1 | [profile:11](../../resources/views/components/character/profile.blade.php#L11) |
| `items-baseline` | 3 | 2 | [game-account-summary:17](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L17), [downloads:35](../../resources/views/themes/main/partials/content/downloads.blade.php#L35) |
| `items-center` | 124 | 51 | [profile:39](../../resources/views/components/character/profile.blade.php#L39), [primary-button:4](../../resources/views/components/forms/primary-button.blade.php#L4) |
| `items-end` | 1 | 1 | [guild-catalog:2](../../resources/views/livewire/public/game-guild/guild-catalog.blade.php#L2) |
| `items-start` | 27 | 24 | [profile:8](../../resources/views/components/character/profile.blade.php#L8), [confirmation-dialog:11](../../resources/views/components/forms/confirmation-dialog.blade.php#L11) |
| `justify-between` | 50 | 31 | [confirmation-dialog:11](../../resources/views/components/forms/confirmation-dialog.blade.php#L11), [searchable-option-picker:51](../../resources/views/components/forms/searchable-option-picker.blade.php#L51) |
| `justify-center` | 22 | 17 | [primary-button:4](../../resources/views/components/forms/primary-button.blade.php#L4), [primary-link:3](../../resources/views/components/forms/primary-link.blade.php#L3) |
| `justify-end` | 23 | 19 | [confirmation-dialog:19](../../resources/views/components/forms/confirmation-dialog.blade.php#L19), [character-image-form:51](../../resources/views/livewire/public/account/character-image-form.blade.php#L51) |
| `justify-start` | 2 | 2 | [index:8](../../resources/views/themes/main/pages/account/support/index.blade.php#L8), [death-cause:12](../../resources/views/themes/main/partials/characters/death-cause.blade.php#L12) |
| `left-0` | 2 | 2 | [searchable-option-picker:46](../../resources/views/components/forms/searchable-option-picker.blade.php#L46), [topbar-links:18](../../resources/views/themes/main/partials/topbar-links.blade.php#L18) |
| `left-1` | 1 | 1 | [gallery-step-buttons:7](../../resources/views/themes/main/partials/gallery-step-buttons.blade.php#L7) |
| `left-1/2` | 1 | 1 | [recruitment-mode:28](../../resources/views/components/guild/recruitment-mode.blade.php#L28) |
| `lg:-order-1` | 1 | 1 | [app:35](../../resources/views/themes/main/layouts/app.blade.php#L35) |
| `lg:-order-2` | 1 | 1 | [app:38](../../resources/views/themes/main/layouts/app.blade.php#L38) |
| `lg:block` | 4 | 2 | [app:49](../../resources/views/themes/main/layouts/app.blade.php#L49), [header:10](../../resources/views/themes/main/partials/header.blade.php#L10) |
| `lg:col-span-1` | 1 | 1 | [guild-recruitment:21](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L21) |
| `lg:flex` | 2 | 2 | [support-ticket-form:113](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L113), [sticky-topbar:7](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L7) |
| `lg:flex-1` | 1 | 1 | [support-ticket-form:114](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L114) |
| `lg:flex-none` | 1 | 1 | [support-ticket-form:123](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L123) |
| `lg:grid-cols-2` | 1 | 1 | [security:24](../../resources/views/themes/main/pages/account/security.blade.php#L24) |
| `lg:grid-cols-3` | 1 | 1 | [guild-recruitment:20](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L20) |
| `lg:grid-cols-[15.3425rem_minmax(0,1fr)_16.245rem]` | 1 | 1 | [app:44](../../resources/views/themes/main/layouts/app.blade.php#L44) |
| `lg:hidden` | 3 | 3 | [app:58](../../resources/views/themes/main/layouts/app.blade.php#L58), [back-to-top:7](../../resources/views/themes/main/partials/back-to-top.blade.php#L7) |
| `lg:items-end` | 1 | 1 | [support-ticket-form:113](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L113) |
| `lg:order-1` | 1 | 1 | [app:49](../../resources/views/themes/main/layouts/app.blade.php#L49) |
| `lg:order-2` | 1 | 1 | [main-content:2](../../resources/views/themes/main/layouts/main-content.blade.php#L2) |
| `lg:order-3` | 1 | 1 | [app:63](../../resources/views/themes/main/layouts/app.blade.php#L63) |
| `lg:self-start` | 2 | 1 | [app:49](../../resources/views/themes/main/layouts/app.blade.php#L49) |
| `lg:sticky` | 2 | 1 | [app:49](../../resources/views/themes/main/layouts/app.blade.php#L49) |
| `lg:top-20` | 2 | 1 | [app:49](../../resources/views/themes/main/layouts/app.blade.php#L49) |
| `list-none` | 5 | 5 | [guild-members:41](../../resources/views/livewire/public/game-guild/guild-members.blade.php#L41), [game-account-summary:151](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L151) |
| `md:flex-row` | 6 | 3 | [agreement-acceptance-form:47](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L47), [agreement-preference-form:26](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L26) |
| `md:grid-cols-2` | 11 | 7 | [profile-form:38](../../resources/views/livewire/public/account/profile-form.blade.php#L38), [password-change-form:40](../../resources/views/livewire/public/auth/password-change-form.blade.php#L40) |
| `md:grid-cols-[auto_1fr]` | 1 | 1 | [public-two-factor-manager:41](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L41) |
| `md:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]` | 1 | 1 | [profile-form:20](../../resources/views/livewire/public/account/profile-form.blade.php#L20) |
| `md:items-start` | 6 | 3 | [agreement-acceptance-form:47](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L47), [agreement-preference-form:26](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L26) |
| `md:justify-between` | 6 | 3 | [agreement-acceptance-form:47](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L47), [agreement-preference-form:26](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L26) |
| `order-1` | 1 | 1 | [main-content:3](../../resources/views/themes/main/layouts/main-content.blade.php#L3) |
| `order-3` | 1 | 1 | [main-content:4](../../resources/views/themes/main/layouts/main-content.blade.php#L4) |
| `order-last` | 1 | 1 | [app:58](../../resources/views/themes/main/layouts/app.blade.php#L58) |
| `place-items-center` | 14 | 11 | [profile:19](../../resources/views/components/character/profile.blade.php#L19), [confirmation-dialog:14](../../resources/views/components/forms/confirmation-dialog.blade.php#L14) |
| `relative` | 23 | 19 | [profile:11](../../resources/views/components/character/profile.blade.php#L11), [searchable-option-picker:27](../../resources/views/components/forms/searchable-option-picker.blade.php#L27) |
| `right-0` | 9 | 8 | [searchable-option-picker:46](../../resources/views/components/forms/searchable-option-picker.blade.php#L46), [war-status:16](../../resources/views/components/guild/war-status.blade.php#L16) |
| `right-1` | 1 | 1 | [gallery-step-buttons:8](../../resources/views/themes/main/partials/gallery-step-buttons.blade.php#L8) |
| `right-[calc(1rem+env(safe-area-inset-right))]` | 1 | 1 | [back-to-top:4](../../resources/views/themes/main/partials/back-to-top.blade.php#L4) |
| `self-stretch` | 1 | 1 | [profile:65](../../resources/views/components/character/profile.blade.php#L65) |
| `shrink-0` | 30 | 22 | [profile:19](../../resources/views/components/character/profile.blade.php#L19), [confirmation-dialog:14](../../resources/views/components/forms/confirmation-dialog.blade.php#L14) |
| `sm:col-span-2` | 2 | 2 | [guild-recruitment:21](../../resources/views/livewire/public/game-guild/guild-recruitment.blade.php#L21), [house-catalog:29](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L29) |
| `sm:flex` | 2 | 2 | [livewire:39](../../resources/views/themes/main/pagination/livewire.blade.php#L39), [simple:28](../../resources/views/themes/main/pagination/simple.blade.php#L28) |
| `sm:flex-row` | 23 | 21 | [war-card:73](../../resources/views/components/guild/war-card.blade.php#L73), [agreement-acceptance-form:132](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L132) |
| `sm:flex-wrap` | 1 | 1 | [guild-profile:13](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L13) |
| `sm:grid-cols-2` | 15 | 13 | [public-two-factor-manager:18](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L18), [account-guilds:7](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L7) |
| `sm:grid-cols-3` | 2 | 2 | [profile:25](../../resources/views/components/house/profile.blade.php#L25), [character-highscores:13](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L13) |
| `sm:grid-cols-[minmax(0,1fr)_auto]` | 3 | 2 | [character-search:8](../../resources/views/livewire/public/game-character/character-search.blade.php#L8), [house-catalog:49](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L49) |
| `sm:inline` | 1 | 1 | [war-card:62](../../resources/views/components/guild/war-card.blade.php#L62) |
| `sm:items-baseline` | 1 | 1 | [homepage-news-list:20](../../resources/views/livewire/public/content/homepage-news-list.blade.php#L20) |
| `sm:items-center` | 16 | 16 | [war-card:73](../../resources/views/components/guild/war-card.blade.php#L73), [agreement-acceptance-form:132](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L132) |
| `sm:items-end` | 1 | 1 | [character-search:8](../../resources/views/livewire/public/game-character/character-search.blade.php#L8) |
| `sm:items-start` | 4 | 4 | [account-support-ticket-list:25](../../resources/views/livewire/public/support/account-support-ticket-list.blade.php#L25), [account-support-ticket-thread:23](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L23) |
| `sm:justify-between` | 21 | 20 | [war-card:73](../../resources/views/components/guild/war-card.blade.php#L73), [agreement-acceptance-form:132](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L132) |
| `sm:justify-end` | 6 | 5 | [profile-form:114](../../resources/views/livewire/public/account/profile-form.blade.php#L114), [security-recovery-key-form:176](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L176) |
| `sticky` | 1 | 1 | [app:35](../../resources/views/themes/main/layouts/app.blade.php#L35) |
| `table-fixed` | 1 | 1 | [game-account-summary:63](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L63) |
| `top-0` | 1 | 1 | [app:35](../../resources/views/themes/main/layouts/app.blade.php#L35) |
| `top-1/2` | 1 | 1 | [gallery-step-buttons:4](../../resources/views/themes/main/partials/gallery-step-buttons.blade.php#L4) |
| `top-full` | 2 | 2 | [war-status:16](../../resources/views/components/guild/war-status.blade.php#L16), [mobile-navigation:17](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L17) |
| `xl:grid-cols-3` | 3 | 3 | [account-support-ticket-thread:103](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L103), [guest-support-ticket-thread:58](../../resources/views/livewire/public/support/guest-support-ticket-thread.blade.php#L58) |
| `z-0` | 1 | 1 | [profile:16](../../resources/views/components/character/profile.blade.php#L16) |
| `z-10` | 3 | 2 | [profile:19](../../resources/views/components/character/profile.blade.php#L19), [sticky-topbar:66](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L66) |
| `z-20` | 8 | 7 | [recruitment-mode:28](../../resources/views/components/guild/recruitment-mode.blade.php#L28), [war-status:16](../../resources/views/components/guild/war-status.blade.php#L16) |
| `z-30` | 2 | 2 | [searchable-option-picker:46](../../resources/views/components/forms/searchable-option-picker.blade.php#L46), [app:35](../../resources/views/themes/main/layouts/app.blade.php#L35) |
| `z-40` | 1 | 1 | [back-to-top:5](../../resources/views/themes/main/partials/back-to-top.blade.php#L5) |
| `z-50` | 7 | 6 | [agreement-acceptance-form:155](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L155), [agreement-preference-form:123](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L123) |

## Media and native controls

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `bg-gradient-to-t` | 1 | 1 | [body-preview:13](../../resources/views/themes/main/partials/content/body-preview.blade.php#L13) |
| `bg-linear-to-br` | 3 | 3 | [profile:6](../../resources/views/components/character/profile.blade.php#L6), [profile:3](../../resources/views/components/house/profile.blade.php#L3) |
| `object-contain` | 4 | 4 | [image-upload:21](../../resources/views/components/forms/image-upload.blade.php#L21), [gallery-viewer:19](../../resources/views/components/gallery-viewer.blade.php#L19) |
| `object-cover` | 5 | 4 | [profile:16](../../resources/views/components/character/profile.blade.php#L16), [avatar:8](../../resources/views/components/guild/avatar.blade.php#L8) |

## Motion and interaction

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `-translate-x-1/2` | 1 | 1 | [recruitment-mode:28](../../resources/views/components/guild/recruitment-mode.blade.php#L28) |
| `-translate-y-1/2` | 1 | 1 | [gallery-step-buttons:4](../../resources/views/themes/main/partials/gallery-step-buttons.blade.php#L4) |
| `cursor-help` | 2 | 2 | [recruitment-mode:22](../../resources/views/components/guild/recruitment-mode.blade.php#L22), [rent-protection-tooltip:10](../../resources/views/components/house/rent-protection-tooltip.blade.php#L10) |
| `cursor-not-allowed` | 6 | 4 | [account-guilds:51](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L51), [guild-application-form:3](../../resources/views/livewire/public/game-guild/guild-application-form.blade.php#L3) |
| `cursor-pointer` | 8 | 7 | [gallery-viewer:10](../../resources/views/components/gallery-viewer.blade.php#L10), [create-character-form:48](../../resources/views/livewire/public/account/create-character-form.blade.php#L48) |
| `disabled:cursor-default` | 1 | 1 | [sticky-topbar:82](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L82) |
| `disabled:cursor-not-allowed` | 26 | 19 | [primary-button:5](../../resources/views/components/forms/primary-button.blade.php#L5), [agreement-acceptance-form:68](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L68) |
| `disabled:cursor-wait` | 4 | 2 | [homepage-news-list:61](../../resources/views/livewire/public/content/homepage-news-list.blade.php#L61), [livewire:34](../../resources/views/themes/main/pagination/livewire.blade.php#L34) |
| `disabled:opacity-40` | 2 | 2 | [character-image-form:61](../../resources/views/livewire/public/account/character-image-form.blade.php#L61), [guild-war-diplomacy:124](../../resources/views/livewire/public/game-guild/guild-war-diplomacy.blade.php#L124) |
| `disabled:opacity-50` | 8 | 7 | [primary-button:5](../../resources/views/components/forms/primary-button.blade.php#L5), [agreement-acceptance-form:68](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L68) |
| `disabled:opacity-60` | 20 | 15 | [agreement-acceptance-form:142](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L142), [email-change-form:106](../../resources/views/livewire/public/account/email-change-form.blade.php#L106) |
| `disabled:opacity-70` | 1 | 1 | [support-ticket-form:67](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L67) |
| `file:cursor-pointer` | 2 | 2 | [account-support-ticket-thread:201](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L201), [support-ticket-form:180](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L180) |
| `has-disabled:cursor-not-allowed` | 1 | 1 | [create-character-form:84](../../resources/views/livewire/public/account/create-character-form.blade.php#L84) |
| `has-disabled:opacity-50` | 1 | 1 | [create-character-form:84](../../resources/views/livewire/public/account/create-character-form.blade.php#L84) |
| `opacity-50` | 1 | 1 | [gallery-step-buttons:10](../../resources/views/themes/main/partials/gallery-step-buttons.blade.php#L10) |
| `opacity-80` | 1 | 1 | [profile:17](../../resources/views/components/character/profile.blade.php#L17) |
| `pointer-events-none` | 5 | 5 | [profile:16](../../resources/views/components/character/profile.blade.php#L16), [guild-application-form:11](../../resources/views/livewire/public/game-guild/guild-application-form.blade.php#L11) |
| `rotate-180` | 1 | 1 | [gallery-step-buttons:10](../../resources/views/themes/main/partials/gallery-step-buttons.blade.php#L10) |
| `select-none` | 1 | 1 | [gallery-viewer:5](../../resources/views/components/gallery-viewer.blade.php#L5) |
| `transition` | 125 | 44 | [searchable-option-picker:32](../../resources/views/components/forms/searchable-option-picker.blade.php#L32), [agreement-acceptance-form:57](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L57) |
| `transition-colors` | 1 | 1 | [downloads:51](../../resources/views/themes/main/partials/content/downloads.blade.php#L51) |
| `translate-y-[3px]` | 1 | 1 | [rent-status:33](../../resources/views/components/house/rent-status.blade.php#L33) |

## Overflow and scrolling

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `overflow-hidden` | 14 | 14 | [profile:19](../../resources/views/components/character/profile.blade.php#L19), [avatar:3](../../resources/views/components/guild/avatar.blade.php#L3) |
| `overflow-x-auto` | 11 | 9 | [character-highscores:60](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L60), [character-online:36](../../resources/views/livewire/public/game-character/character-online.blade.php#L36) |
| `overflow-y-auto` | 20 | 18 | [confirmation-dialog:6](../../resources/views/components/forms/confirmation-dialog.blade.php#L6), [searchable-option-picker:46](../../resources/views/components/forms/searchable-option-picker.blade.php#L46) |
| `overscroll-contain` | 2 | 2 | [account-guilds:16](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L16), [mobile-navigation:18](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L18) |
| `scroll-mt-24` | 11 | 10 | [registration-form:21](../../resources/views/livewire/public/auth/registration-form.blade.php#L21), [changelog-index-list:5](../../resources/views/livewire/public/content/changelog-index-list.blade.php#L5) |
| `scroll-mt-6` | 3 | 1 | [security:64](../../resources/views/themes/main/pages/account/security.blade.php#L64) |
| `theme-scrollbar` | 11 | 8 | [agreement-preference-form:151](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L151), [account-guilds:16](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L16) |

## Palette and gradients

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `accent-amber-400` | 4 | 3 | [create-character-form:55](../../resources/views/livewire/public/account/create-character-form.blade.php#L55), [create-guild-form:19](../../resources/views/livewire/public/game-guild/create-guild-form.blade.php#L19) |
| `accent-red-400` | 1 | 1 | [delete-character-form:39](../../resources/views/livewire/public/account/delete-character-form.blade.php#L39) |
| `backdrop:bg-black/70` | 1 | 1 | [house-auction-panel:73](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L73) |
| `backdrop:bg-black/75` | 9 | 9 | [confirmation-dialog:8](../../resources/views/components/forms/confirmation-dialog.blade.php#L8), [character-image-form:14](../../resources/views/livewire/public/account/character-image-form.blade.php#L14) |
| `backdrop:bg-black/80` | 1 | 1 | [gallery-viewer:5](../../resources/views/components/gallery-viewer.blade.php#L5) |
| `bg-[radial-gradient(circle_at_top,_rgba(120,113,108,0.25),_transparent_34rem)]` | 1 | 1 | [app:34](../../resources/views/themes/main/layouts/app.blade.php#L34) |
| `bg-amber-300` | 2 | 2 | [security-recovery-key-form:248](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L248), [character-search:29](../../resources/views/livewire/public/game-character/character-search.blade.php#L29) |
| `bg-amber-400` | 27 | 23 | [agreement-acceptance-form:141](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L141), [email-change-form:105](../../resources/views/livewire/public/account/email-change-form.blade.php#L105) |
| `bg-amber-400/10` | 2 | 2 | [profile:40](../../resources/views/components/character/profile.blade.php#L40), [downloads:51](../../resources/views/themes/main/partials/content/downloads.blade.php#L51) |
| `bg-amber-950` | 2 | 2 | [character-image-form:60](../../resources/views/livewire/public/account/character-image-form.blade.php#L60), [death-cause:16](../../resources/views/themes/main/partials/characters/death-cause.blade.php#L16) |
| `bg-amber-950/20` | 13 | 11 | [admission-result:4](../../resources/views/components/guild/admission-result.blade.php#L4), [email-change-form:30](../../resources/views/livewire/public/account/email-change-form.blade.php#L30) |
| `bg-amber-950/30` | 20 | 17 | [primary-button:6](../../resources/views/components/forms/primary-button.blade.php#L6), [primary-link:4](../../resources/views/components/forms/primary-link.blade.php#L4) |
| `bg-amber-950/35` | 1 | 1 | [war-card:7](../../resources/views/components/guild/war-card.blade.php#L7) |
| `bg-amber-950/40` | 10 | 7 | [create-character-form:18](../../resources/views/livewire/public/account/create-character-form.blade.php#L18), [security-recovery-key-form:57](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L57) |
| `bg-amber-950/60` | 1 | 1 | [create-character-form:166](../../resources/views/livewire/public/account/create-character-form.blade.php#L166) |
| `bg-amber-950/90` | 1 | 1 | [announcement:5](../../resources/views/themes/main/partials/announcement.blade.php#L5) |
| `bg-black/75` | 4 | 4 | [agreement-acceptance-form:155](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L155), [agreement-preference-form:123](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L123) |
| `bg-current` | 2 | 2 | [profile:56](../../resources/views/components/character/profile.blade.php#L56), [war-card:24](../../resources/views/components/guild/war-card.blade.php#L24) |
| `bg-emerald-950` | 4 | 4 | [profile:53](../../resources/views/components/character/profile.blade.php#L53), [game-account-summary:23](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L23) |
| `bg-emerald-950/20` | 1 | 1 | [guild-war-diplomacy:16](../../resources/views/livewire/public/game-guild/guild-war-diplomacy.blade.php#L16) |
| `bg-emerald-950/30` | 9 | 9 | [feedback:9](../../resources/views/components/guild/feedback.blade.php#L9), [agreement-acceptance-form:11](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L11) |
| `bg-emerald-950/40` | 21 | 21 | [status-message:11](../../resources/views/components/forms/status-message.blade.php#L11), [war-card:22](../../resources/views/components/guild/war-card.blade.php#L22) |
| `bg-emerald-950/90` | 1 | 1 | [announcement:4](../../resources/views/themes/main/partials/announcement.blade.php#L4) |
| `bg-red-400` | 4 | 4 | [security-recovery-key-form:186](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L186), [recovery-key-change-report:51](../../resources/views/themes/main/pages/account/recovery-key-change-report.blade.php#L51) |
| `bg-red-950` | 4 | 4 | [delete-character-form:56](../../resources/views/livewire/public/account/delete-character-form.blade.php#L56), [death-cause:15](../../resources/views/themes/main/partials/characters/death-cause.blade.php#L15) |
| `bg-red-950/20` | 2 | 2 | [recovery-key-change-report:13](../../resources/views/themes/main/pages/account/recovery-key-change-report.blade.php#L13), [email-change-security:24](../../resources/views/themes/main/pages/auth/email-change-security.blade.php#L24) |
| `bg-red-950/30` | 3 | 3 | [primary-button:8](../../resources/views/components/forms/primary-button.blade.php#L8), [war-action-dialog:16](../../resources/views/livewire/public/game-guild/war-action-dialog.blade.php#L16) |
| `bg-red-950/40` | 36 | 31 | [status-message:13](../../resources/views/components/forms/status-message.blade.php#L13), [feedback:3](../../resources/views/components/guild/feedback.blade.php#L3) |
| `bg-red-950/80` | 1 | 1 | [profile:77](../../resources/views/components/character/profile.blade.php#L77) |
| `bg-red-950/90` | 1 | 1 | [announcement:6](../../resources/views/themes/main/partials/announcement.blade.php#L6) |
| `bg-sky-950` | 2 | 2 | [profile:45](../../resources/views/components/character/profile.blade.php#L45), [death-cause:17](../../resources/views/themes/main/partials/characters/death-cause.blade.php#L17) |
| `bg-sky-950/30` | 1 | 1 | [status-message:10](../../resources/views/components/forms/status-message.blade.php#L10) |
| `bg-sky-950/90` | 1 | 1 | [announcement:7](../../resources/views/themes/main/partials/announcement.blade.php#L7) |
| `bg-stone-800` | 4 | 3 | [searchable-option-picker:53](../../resources/views/components/forms/searchable-option-picker.blade.php#L53), [house-catalog:77](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L77) |
| `bg-stone-800/30` | 1 | 1 | [war-card:8](../../resources/views/components/guild/war-card.blade.php#L8) |
| `bg-stone-800/60` | 1 | 1 | [war-side-badge:5](../../resources/views/components/guild/war-side-badge.blade.php#L5) |
| `bg-stone-800/70` | 1 | 1 | [war-card:23](../../resources/views/components/guild/war-card.blade.php#L23) |
| `bg-stone-900` | 12 | 11 | [confirmation-dialog:7](../../resources/views/components/forms/confirmation-dialog.blade.php#L7), [character-image-form:14](../../resources/views/livewire/public/account/character-image-form.blade.php#L14) |
| `bg-stone-900/40` | 1 | 1 | [house-catalog:43](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L43) |
| `bg-stone-900/50` | 1 | 1 | [downloads:3](../../resources/views/themes/main/partials/content/downloads.blade.php#L3) |
| `bg-stone-900/60` | 4 | 4 | [house-catalog:2](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L2), [account-support-ticket-thread:219](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L219) |
| `bg-stone-900/70` | 13 | 5 | [login-form:43](../../resources/views/livewire/public/auth/login-form.blade.php#L43), [account-support-ticket-list:10](../../resources/views/livewire/public/support/account-support-ticket-list.blade.php#L10) |
| `bg-stone-900/80` | 33 | 23 | [create-character-form:105](../../resources/views/livewire/public/account/create-character-form.blade.php#L105), [email-change-form:26](../../resources/views/livewire/public/account/email-change-form.blade.php#L26) |
| `bg-stone-900/90` | 8 | 6 | [create-character-form:2](../../resources/views/livewire/public/account/create-character-form.blade.php#L2), [delete-character-form:2](../../resources/views/livewire/public/account/delete-character-form.blade.php#L2) |
| `bg-stone-900/95` | 1 | 1 | [sticky-topbar:2](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L2) |
| `bg-stone-950` | 144 | 61 | [profile:54](../../resources/views/components/character/profile.blade.php#L54), [image-upload:7](../../resources/views/components/forms/image-upload.blade.php#L7) |
| `bg-stone-950/25` | 1 | 1 | [ban:79](../../resources/views/themes/main/pages/account/ban.blade.php#L79) |
| `bg-stone-950/30` | 8 | 7 | [account-guilds:3](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L3), [guild-application-form:12](../../resources/views/livewire/public/game-guild/guild-application-form.blade.php#L12) |
| `bg-stone-950/35` | 1 | 1 | [war-card:3](../../resources/views/components/guild/war-card.blade.php#L3) |
| `bg-stone-950/40` | 11 | 11 | [create-character-form:158](../../resources/views/livewire/public/account/create-character-form.blade.php#L158), [guild-catalog:22](../../resources/views/livewire/public/game-guild/guild-catalog.blade.php#L22) |
| `bg-stone-950/45` | 4 | 2 | [profile:65](../../resources/views/components/character/profile.blade.php#L65), [death-history:8](../../resources/views/themes/main/partials/characters/death-history.blade.php#L8) |
| `bg-stone-950/50` | 9 | 6 | [agreement-acceptance-form:98](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L98), [agreement-preference-form:77](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L77) |
| `bg-stone-950/60` | 9 | 6 | [profile:20](../../resources/views/components/character/profile.blade.php#L20), [avatar:4](../../resources/views/components/guild/avatar.blade.php#L4) |
| `bg-stone-950/70` | 10 | 7 | [agreement-acceptance-form:46](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L46), [agreement-preference-form:25](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L25) |
| `bg-stone-950/80` | 7 | 4 | [create-character-form:30](../../resources/views/livewire/public/account/create-character-form.blade.php#L30), [security-recovery-key-form:160](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L160) |
| `bg-stone-950/85` | 1 | 1 | [gallery-step-buttons:5](../../resources/views/themes/main/partials/gallery-step-buttons.blade.php#L5) |
| `bg-white` | 1 | 1 | [public-two-factor-manager:43](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L43) |
| `border-amber-300` | 6 | 3 | [security-recovery-key-form:88](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L88), [preview:9](../../resources/views/themes/main/pages/agreements/preview.blade.php#L9) |
| `border-amber-400` | 31 | 26 | [agreement-acceptance-form:141](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L141), [email-change-form:105](../../resources/views/livewire/public/account/email-change-form.blade.php#L105) |
| `border-amber-400/60` | 1 | 1 | [create-character-form:166](../../resources/views/livewire/public/account/create-character-form.blade.php#L166) |
| `border-amber-500` | 1 | 1 | [character-image-form:60](../../resources/views/livewire/public/account/character-image-form.blade.php#L60) |
| `border-amber-500/20` | 2 | 1 | [create-character-form:96](../../resources/views/livewire/public/account/create-character-form.blade.php#L96) |
| `border-amber-500/25` | 6 | 5 | [profile:6](../../resources/views/components/character/profile.blade.php#L6), [avatar:4](../../resources/views/components/guild/avatar.blade.php#L4) |
| `border-amber-500/30` | 6 | 4 | [create-character-form:18](../../resources/views/livewire/public/account/create-character-form.blade.php#L18), [account-houses:29](../../resources/views/livewire/public/game-house/account-houses.blade.php#L29) |
| `border-amber-500/40` | 4 | 3 | [guild-war-diplomacy:123](../../resources/views/livewire/public/game-guild/guild-war-diplomacy.blade.php#L123), [account-house-warnings:5](../../resources/views/livewire/public/game-house/account-house-warnings.blade.php#L5) |
| `border-amber-500/50` | 4 | 4 | [primary-button:6](../../resources/views/components/forms/primary-button.blade.php#L6), [primary-link:4](../../resources/views/components/forms/primary-link.blade.php#L4) |
| `border-amber-500/60` | 6 | 6 | [character-search:58](../../resources/views/livewire/public/game-character/character-search.blade.php#L58), [guild-war-list:8](../../resources/views/livewire/public/game-guild/guild-war-list.blade.php#L8) |
| `border-amber-500/70` | 4 | 4 | [agreement-acceptance-form:56](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L56), [agreement-preference-form:38](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L38) |
| `border-amber-600/30` | 1 | 1 | [war-card:7](../../resources/views/components/guild/war-card.blade.php#L7) |
| `border-amber-700` | 10 | 10 | [status-message:12](../../resources/views/components/forms/status-message.blade.php#L12), [delete-character-form:4](../../resources/views/livewire/public/account/delete-character-form.blade.php#L4) |
| `border-amber-700/40` | 2 | 1 | [war-declaration-dialog:20](../../resources/views/livewire/public/game-guild/war-declaration-dialog.blade.php#L20) |
| `border-amber-700/50` | 17 | 13 | [confirmation-dialog:7](../../resources/views/components/forms/confirmation-dialog.blade.php#L7), [admission-result:4](../../resources/views/components/guild/admission-result.blade.php#L4) |
| `border-amber-700/60` | 8 | 8 | [recruitment-mode:29](../../resources/views/components/guild/recruitment-mode.blade.php#L29), [war-status:17](../../resources/views/components/guild/war-status.blade.php#L17) |
| `border-amber-700/70` | 1 | 1 | [email-change-form:30](../../resources/views/livewire/public/account/email-change-form.blade.php#L30) |
| `border-amber-800/80` | 3 | 3 | [account-support-ticket-list:34](../../resources/views/livewire/public/support/account-support-ticket-list.blade.php#L34), [account-support-ticket-thread:33](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L33) |
| `border-amber-900/70` | 2 | 2 | [account-support-ticket-thread:63](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L63), [guest-support-ticket-thread:32](../../resources/views/livewire/public/support/guest-support-ticket-thread.blade.php#L32) |
| `border-emerald-400/60` | 2 | 2 | [right-sidebar:8](../../resources/views/themes/main/partials/right-sidebar.blade.php#L8), [sticky-topbar:23](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L23) |
| `border-emerald-500/40` | 2 | 2 | [profile:53](../../resources/views/components/character/profile.blade.php#L53), [war-card:22](../../resources/views/components/guild/war-card.blade.php#L22) |
| `border-emerald-500/70` | 1 | 1 | [agreement-preference-form:74](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L74) |
| `border-emerald-600/50` | 1 | 1 | [game-account-summary:23](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L23) |
| `border-emerald-600/70` | 1 | 1 | [announcement:4](../../resources/views/themes/main/partials/announcement.blade.php#L4) |
| `border-emerald-700` | 22 | 21 | [status-message:11](../../resources/views/components/forms/status-message.blade.php#L11), [feedback:9](../../resources/views/components/guild/feedback.blade.php#L9) |
| `border-emerald-700/50` | 1 | 1 | [guild-war-diplomacy:16](../../resources/views/livewire/public/game-guild/guild-war-diplomacy.blade.php#L16) |
| `border-emerald-800` | 7 | 7 | [agreement-acceptance-form:11](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L11), [login-form:13](../../resources/views/livewire/public/auth/login-form.blade.php#L13) |
| `border-red-400` | 6 | 5 | [email-change-form:40](../../resources/views/livewire/public/account/email-change-form.blade.php#L40), [security-recovery-key-form:151](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L151) |
| `border-red-400/30` | 1 | 1 | [ban:14](../../resources/views/themes/main/pages/account/ban.blade.php#L14) |
| `border-red-400/60` | 3 | 3 | [delete-character-form:55](../../resources/views/livewire/public/account/delete-character-form.blade.php#L55), [right-sidebar:31](../../resources/views/themes/main/partials/right-sidebar.blade.php#L31) |
| `border-red-500` | 1 | 1 | [public-two-factor-manager:92](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L92) |
| `border-red-500/40` | 2 | 2 | [profile:77](../../resources/views/components/character/profile.blade.php#L77), [war-side-badge:4](../../resources/views/components/guild/war-side-badge.blade.php#L4) |
| `border-red-500/50` | 2 | 2 | [primary-button:8](../../resources/views/components/forms/primary-button.blade.php#L8), [guild-profile:103](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L103) |
| `border-red-500/70` | 1 | 1 | [agreement-preference-form:73](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L73) |
| `border-red-600/70` | 1 | 1 | [announcement:6](../../resources/views/themes/main/partials/announcement.blade.php#L6) |
| `border-red-700` | 11 | 9 | [status-message:13](../../resources/views/components/forms/status-message.blade.php#L13), [feedback:3](../../resources/views/components/guild/feedback.blade.php#L3) |
| `border-red-700/60` | 3 | 3 | [create-character-form:146](../../resources/views/livewire/public/account/create-character-form.blade.php#L146), [war-action-dialog:16](../../resources/views/livewire/public/game-guild/war-action-dialog.blade.php#L16) |
| `border-red-800` | 24 | 20 | [agreement-acceptance-form:21](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L21), [agreement-preference-form:65](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L65) |
| `border-red-900/70` | 2 | 2 | [recovery-key-change-report:13](../../resources/views/themes/main/pages/account/recovery-key-change-report.blade.php#L13), [email-change-security:24](../../resources/views/themes/main/pages/auth/email-change-security.blade.php#L24) |
| `border-sky-500/40` | 1 | 1 | [profile:45](../../resources/views/components/character/profile.blade.php#L45) |
| `border-sky-600/70` | 1 | 1 | [announcement:7](../../resources/views/themes/main/partials/announcement.blade.php#L7) |
| `border-sky-700` | 2 | 2 | [status-message:10](../../resources/views/components/forms/status-message.blade.php#L10), [death-cause:17](../../resources/views/themes/main/partials/characters/death-cause.blade.php#L17) |
| `border-stone-500/60` | 1 | 1 | [sticky-topbar:26](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L26) |
| `border-stone-600` | 85 | 38 | [profile:54](../../resources/views/components/character/profile.blade.php#L54), [image-upload:7](../../resources/views/components/forms/image-upload.blade.php#L7) |
| `border-stone-700` | 235 | 86 | [image-upload:21](../../resources/views/components/forms/image-upload.blade.php#L21), [searchable-option-picker:31](../../resources/views/components/forms/searchable-option-picker.blade.php#L31) |
| `border-stone-700/60` | 5 | 2 | [war-card:8](../../resources/views/components/guild/war-card.blade.php#L8), [ban:50](../../resources/views/themes/main/pages/account/ban.blade.php#L50) |
| `border-stone-700/70` | 3 | 3 | [profile:88](../../resources/views/components/character/profile.blade.php#L88), [guild-war-diplomacy:98](../../resources/views/livewire/public/game-guild/guild-war-diplomacy.blade.php#L98) |
| `border-stone-700/80` | 5 | 3 | [profile:65](../../resources/views/components/character/profile.blade.php#L65), [ban:43](../../resources/views/themes/main/pages/account/ban.blade.php#L43) |
| `border-stone-800` | 45 | 17 | [searchable-option-picker:46](../../resources/views/components/forms/searchable-option-picker.blade.php#L46), [agreement-acceptance-form:161](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L161) |
| `border-white/25` | 1 | 1 | [gallery-step-buttons:5](../../resources/views/themes/main/partials/gallery-step-buttons.blade.php#L5) |
| `decoration-current/50` | 1 | 1 | [announcement:26](../../resources/views/themes/main/partials/announcement.blade.php#L26) |
| `decoration-stone-500` | 5 | 4 | [character-online:50](../../resources/views/livewire/public/game-character/character-online.blade.php#L50), [guild-war-profile:30](../../resources/views/livewire/public/game-guild/guild-war-profile.blade.php#L30) |
| `disabled:bg-stone-800` | 1 | 1 | [sticky-topbar:82](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L82) |
| `disabled:hover:border-stone-600` | 1 | 1 | [security-recovery-key-form:101](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L101) |
| `disabled:hover:text-stone-200` | 1 | 1 | [security-recovery-key-form:101](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L101) |
| `disabled:text-stone-500` | 1 | 1 | [game-account-summary:221](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L221) |
| `divide-stone-700` | 11 | 11 | [character-highscores:61](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L61), [character-online:37](../../resources/views/livewire/public/game-character/character-online.blade.php#L37) |
| `divide-stone-800` | 8 | 7 | [character-highscores:70](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L70), [character-online:45](../../resources/views/livewire/public/game-character/character-online.blade.php#L45) |
| `even:bg-stone-800/40` | 1 | 1 | [house-catalog:84](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L84) |
| `even:bg-stone-900/40` | 1 | 1 | [bid-history:19](../../resources/views/themes/main/partials/houses/bid-history.blade.php#L19) |
| `file:bg-amber-400` | 2 | 2 | [account-support-ticket-thread:201](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L201), [support-ticket-form:180](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L180) |
| `file:bg-stone-800` | 1 | 1 | [image-upload:8](../../resources/views/components/forms/image-upload.blade.php#L8) |
| `file:text-amber-200` | 1 | 1 | [image-upload:8](../../resources/views/components/forms/image-upload.blade.php#L8) |
| `file:text-stone-950` | 2 | 2 | [account-support-ticket-thread:201](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L201), [support-ticket-form:180](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L180) |
| `focus-visible:outline-amber-300` | 30 | 25 | [confirmation-dialog:15](../../resources/views/components/forms/confirmation-dialog.blade.php#L15), [primary-button:7](../../resources/views/components/forms/primary-button.blade.php#L7) |
| `focus-visible:outline-amber-400` | 3 | 3 | [create-character-form:168](../../resources/views/livewire/public/account/create-character-form.blade.php#L168), [guild-members:44](../../resources/views/livewire/public/game-guild/guild-members.blade.php#L44) |
| `focus-visible:outline-red-300` | 1 | 1 | [primary-button:9](../../resources/views/components/forms/primary-button.blade.php#L9) |
| `focus-within:ring-amber-400/50` | 2 | 1 | [create-character-form:52](../../resources/views/livewire/public/account/create-character-form.blade.php#L52) |
| `focus:border-amber-300` | 42 | 17 | [searchable-option-picker:32](../../resources/views/components/forms/searchable-option-picker.blade.php#L32), [email-change-form:59](../../resources/views/livewire/public/account/email-change-form.blade.php#L59) |
| `focus:border-amber-400` | 3 | 2 | [create-character-form:31](../../resources/views/livewire/public/account/create-character-form.blade.php#L31), [delete-character-form:22](../../resources/views/livewire/public/account/delete-character-form.blade.php#L22) |
| `focus:ring-amber-300` | 5 | 3 | [agreement-acceptance-form:68](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L68), [login-form:215](../../resources/views/livewire/public/auth/login-form.blade.php#L215) |
| `focus:ring-amber-400/20` | 3 | 2 | [create-character-form:32](../../resources/views/livewire/public/account/create-character-form.blade.php#L32), [delete-character-form:22](../../resources/views/livewire/public/account/delete-character-form.blade.php#L22) |
| `from-stone-800` | 2 | 2 | [profile:6](../../resources/views/components/character/profile.blade.php#L6), [profile:3](../../resources/views/components/house/profile.blade.php#L3) |
| `from-stone-800/80` | 1 | 1 | [ban:12](../../resources/views/themes/main/pages/account/ban.blade.php#L12) |
| `from-stone-950/95` | 1 | 1 | [body-preview:13](../../resources/views/themes/main/partials/content/body-preview.blade.php#L13) |
| `group-hover:text-amber-300` | 1 | 1 | [index:20](../../resources/views/themes/main/pages/gallery/index.blade.php#L20) |
| `group-open/menu:border-amber-500/60` | 1 | 1 | [mobile-navigation:3](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L3) |
| `group-open/menu:text-amber-200` | 1 | 1 | [mobile-navigation:3](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L3) |
| `has-checked:bg-amber-950/35` | 2 | 1 | [create-character-form:51](../../resources/views/livewire/public/account/create-character-form.blade.php#L51) |
| `has-checked:border-amber-400/70` | 2 | 1 | [create-character-form:50](../../resources/views/livewire/public/account/create-character-form.blade.php#L50) |
| `has-checked:text-amber-100` | 2 | 1 | [create-character-form:51](../../resources/views/livewire/public/account/create-character-form.blade.php#L51) |
| `hover:bg-amber-200` | 2 | 2 | [security-recovery-key-form:249](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L249), [character-search:29](../../resources/views/livewire/public/game-character/character-search.blade.php#L29) |
| `hover:bg-amber-300` | 26 | 21 | [agreement-acceptance-form:142](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L142), [email-change-form:106](../../resources/views/livewire/public/account/email-change-form.blade.php#L106) |
| `hover:bg-amber-400` | 3 | 3 | [email-verification-invalid:13](../../resources/views/themes/main/pages/auth/email-verification-invalid.blade.php#L13), [email-verified:16](../../resources/views/themes/main/pages/auth/email-verified.blade.php#L16) |
| `hover:bg-amber-400/10` | 1 | 1 | [ban:84](../../resources/views/themes/main/pages/account/ban.blade.php#L84) |
| `hover:bg-amber-900/60` | 1 | 1 | [create-character-form:167](../../resources/views/livewire/public/account/create-character-form.blade.php#L167) |
| `hover:bg-red-300` | 3 | 3 | [security-recovery-key-form:187](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L187), [recovery-key-change-report:52](../../resources/views/themes/main/pages/account/recovery-key-change-report.blade.php#L52) |
| `hover:bg-red-400` | 1 | 1 | [security-recovery-key-form:151](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L151) |
| `hover:bg-red-900` | 1 | 1 | [delete-character-form:56](../../resources/views/livewire/public/account/delete-character-form.blade.php#L56) |
| `hover:bg-red-950/40` | 1 | 1 | [email-change-form:40](../../resources/views/livewire/public/account/email-change-form.blade.php#L40) |
| `hover:bg-red-950/50` | 1 | 1 | [game-account-summary:229](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L229) |
| `hover:bg-stone-800` | 16 | 10 | [confirmation-dialog:14](../../resources/views/components/forms/confirmation-dialog.blade.php#L14), [searchable-option-picker:52](../../resources/views/components/forms/searchable-option-picker.blade.php#L52) |
| `hover:bg-white/10` | 1 | 1 | [announcement:35](../../resources/views/themes/main/partials/announcement.blade.php#L35) |
| `hover:border-amber-300` | 37 | 20 | [primary-button:6](../../resources/views/components/forms/primary-button.blade.php#L6), [primary-link:5](../../resources/views/components/forms/primary-link.blade.php#L5) |
| `hover:border-amber-400` | 9 | 5 | [recruitment-mode:23](../../resources/views/components/guild/recruitment-mode.blade.php#L23), [rent-protection-tooltip:11](../../resources/views/components/house/rent-protection-tooltip.blade.php#L11) |
| `hover:border-amber-500` | 2 | 2 | [album:25](../../resources/views/themes/main/pages/gallery/album.blade.php#L25), [index:13](../../resources/views/themes/main/pages/gallery/index.blade.php#L13) |
| `hover:border-amber-500/50` | 2 | 2 | [guild-catalog:23](../../resources/views/livewire/public/game-guild/guild-catalog.blade.php#L23), [guild-war-list:9](../../resources/views/livewire/public/game-guild/guild-war-list.blade.php#L9) |
| `hover:border-amber-500/60` | 2 | 1 | [create-character-form:50](../../resources/views/livewire/public/account/create-character-form.blade.php#L50) |
| `hover:border-emerald-300` | 1 | 1 | [agreement-preference-form:74](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L74) |
| `hover:border-red-300` | 2 | 2 | [primary-button:8](../../resources/views/components/forms/primary-button.blade.php#L8), [agreement-preference-form:73](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L73) |
| `hover:border-stone-400` | 2 | 1 | [security-recovery-key-form:179](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L179) |
| `hover:border-stone-500` | 1 | 1 | [account-support-ticket-thread:167](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L167) |
| `hover:border-stone-600` | 1 | 1 | [post-card:7](../../resources/views/themes/main/partials/content/post-card.blade.php#L7) |
| `hover:file:bg-amber-300` | 2 | 2 | [account-support-ticket-thread:202](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L202), [support-ticket-form:181](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L181) |
| `hover:ring-amber-300` | 1 | 1 | [gallery-sidebar:16](../../resources/views/themes/main/partials/gallery-sidebar.blade.php#L16) |
| `hover:text-amber-100` | 28 | 18 | [profile:106](../../resources/views/components/character/profile.blade.php#L106), [invitation-target:5](../../resources/views/components/guild/invitation-target.blade.php#L5) |
| `hover:text-amber-200` | 31 | 23 | [agreement-acceptance-form:134](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L134), [agreement-preference-form:143](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L143) |
| `hover:text-amber-300` | 44 | 22 | [searchable-option-picker:52](../../resources/views/components/forms/searchable-option-picker.blade.php#L52), [gallery-viewer:11](../../resources/views/components/gallery-viewer.blade.php#L11) |
| `hover:text-emerald-100` | 2 | 2 | [agreement-preference-form:74](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L74), [registration-form:38](../../resources/views/livewire/public/auth/registration-form.blade.php#L38) |
| `hover:text-red-100` | 1 | 1 | [agreement-preference-form:73](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L73) |
| `hover:text-red-200` | 2 | 2 | [account-support-ticket-thread:233](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L233), [support-ticket-form:212](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L212) |
| `hover:text-red-50` | 2 | 2 | [login-form:25](../../resources/views/livewire/public/auth/login-form.blade.php#L25), [forgot-password:26](../../resources/views/themes/main/pages/auth/forgot-password.blade.php#L26) |
| `hover:text-stone-100` | 1 | 1 | [downloads:29](../../resources/views/themes/main/partials/content/downloads.blade.php#L29) |
| `hover:text-stone-950` | 8 | 5 | [security-recovery-key-form:89](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L89), [email-verification-invalid:13](../../resources/views/themes/main/pages/auth/email-verification-invalid.blade.php#L13) |
| `hover:text-white` | 1 | 1 | [account-support-ticket-thread:167](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L167) |
| `ring-stone-700` | 1 | 1 | [gallery-sidebar:10](../../resources/views/themes/main/partials/gallery-sidebar.blade.php#L10) |
| `shadow-black/20` | 4 | 3 | [create-character-form:2](../../resources/views/livewire/public/account/create-character-form.blade.php#L2), [main-content:2](../../resources/views/themes/main/layouts/main-content.blade.php#L2) |
| `shadow-black/30` | 1 | 1 | [sticky-topbar:67](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L67) |
| `shadow-black/40` | 6 | 5 | [account-guilds:58](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L58), [guild-members:53](../../resources/views/livewire/public/game-guild/guild-members.blade.php#L53) |
| `shadow-black/50` | 1 | 1 | [mobile-navigation:18](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L18) |
| `shadow-emerald-500/20` | 2 | 2 | [right-sidebar:9](../../resources/views/themes/main/partials/right-sidebar.blade.php#L9), [sticky-topbar:23](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L23) |
| `shadow-red-500/20` | 2 | 2 | [right-sidebar:32](../../resources/views/themes/main/partials/right-sidebar.blade.php#L32), [sticky-topbar:25](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L25) |
| `shadow-stone-500/20` | 1 | 1 | [sticky-topbar:26](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L26) |
| `text-amber-100` | 40 | 28 | [confirmation-dialog:12](../../resources/views/components/forms/confirmation-dialog.blade.php#L12), [recruitment-mode:29](../../resources/views/components/guild/recruitment-mode.blade.php#L29) |
| `text-amber-200` | 109 | 58 | [profile:40](../../resources/views/components/character/profile.blade.php#L40), [primary-button:6](../../resources/views/components/forms/primary-button.blade.php#L6) |
| `text-amber-300` | 71 | 44 | [profile:20](../../resources/views/components/character/profile.blade.php#L20), [searchable-option-picker:53](../../resources/views/components/forms/searchable-option-picker.blade.php#L53) |
| `text-amber-400` | 6 | 4 | [agreement-acceptance-form:67](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L67), [login-form:214](../../resources/views/livewire/public/auth/login-form.blade.php#L214) |
| `text-amber-400/70` | 1 | 1 | [create-character-form:114](../../resources/views/livewire/public/account/create-character-form.blade.php#L114) |
| `text-emerald-100` | 21 | 21 | [agreement-acceptance-form:11](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L11), [agreement-preference-form:9](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L9) |
| `text-emerald-200` | 22 | 21 | [profile:53](../../resources/views/components/character/profile.blade.php#L53), [status-message:11](../../resources/views/components/forms/status-message.blade.php#L11) |
| `text-emerald-300` | 1 | 1 | [guild-profile:147](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L147) |
| `text-emerald-50` | 1 | 1 | [password-change-form:12](../../resources/views/livewire/public/auth/password-change-form.blade.php#L12) |
| `text-orange-400` | 1 | 1 | [profile:110](../../resources/views/components/character/profile.blade.php#L110) |
| `text-red-100` | 28 | 22 | [agreement-acceptance-form:21](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L21), [agreement-preference-form:65](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L65) |
| `text-red-200` | 28 | 22 | [profile:78](../../resources/views/components/character/profile.blade.php#L78), [primary-button:8](../../resources/views/components/forms/primary-button.blade.php#L8) |
| `text-red-300` | 72 | 30 | [searchable-option-picker:68](../../resources/views/components/forms/searchable-option-picker.blade.php#L68), [rent-status:14](../../resources/views/components/house/rent-status.blade.php#L14) |
| `text-red-300/60` | 1 | 1 | [game-account-summary:234](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L234) |
| `text-sky-100` | 1 | 1 | [announcement:7](../../resources/views/themes/main/partials/announcement.blade.php#L7) |
| `text-sky-200` | 5 | 5 | [profile:46](../../resources/views/components/character/profile.blade.php#L46), [status-message:10](../../resources/views/components/forms/status-message.blade.php#L10) |
| `text-stone-100` | 150 | 63 | [profile:66](../../resources/views/components/character/profile.blade.php#L66), [confirmation-dialog:7](../../resources/views/components/forms/confirmation-dialog.blade.php#L7) |
| `text-stone-200` | 139 | 56 | [profile:43](../../resources/views/components/character/profile.blade.php#L43), [image-upload:4](../../resources/views/components/forms/image-upload.blade.php#L4) |
| `text-stone-300` | 155 | 74 | [profile:54](../../resources/views/components/character/profile.blade.php#L54), [confirmation-dialog:14](../../resources/views/components/forms/confirmation-dialog.blade.php#L14) |
| `text-stone-400` | 178 | 58 | [profile:70](../../resources/views/components/character/profile.blade.php#L70), [image-upload:10](../../resources/views/components/forms/image-upload.blade.php#L10) |
| `text-stone-50` | 3 | 2 | [profile:36](../../resources/views/components/character/profile.blade.php#L36), [profile:6](../../resources/views/components/house/profile.blade.php#L6) |
| `text-stone-500` | 51 | 22 | [searchable-option-picker:59](../../resources/views/components/forms/searchable-option-picker.blade.php#L59), [war-card:44](../../resources/views/components/guild/war-card.blade.php#L44) |
| `text-stone-600` | 4 | 2 | [livewire:30](../../resources/views/themes/main/pagination/livewire.blade.php#L30), [simple:19](../../resources/views/themes/main/pagination/simple.blade.php#L19) |
| `text-stone-950` | 33 | 28 | [agreement-acceptance-form:142](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L142), [email-change-form:105](../../resources/views/livewire/public/account/email-change-form.blade.php#L105) |
| `text-white` | 5 | 4 | [account-support-ticket-thread:26](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L26), [show:12](../../resources/views/themes/main/pages/support/show.blade.php#L12) |
| `to-stone-900` | 1 | 1 | [ban:12](../../resources/views/themes/main/pages/account/ban.blade.php#L12) |
| `to-stone-950` | 2 | 2 | [profile:6](../../resources/views/components/character/profile.blade.php#L6), [profile:3](../../resources/views/components/house/profile.blade.php#L3) |
| `to-transparent` | 1 | 1 | [body-preview:13](../../resources/views/themes/main/partials/content/body-preview.blade.php#L13) |
| `via-stone-900` | 2 | 2 | [profile:6](../../resources/views/components/character/profile.blade.php#L6), [profile:3](../../resources/views/components/house/profile.blade.php#L3) |

## Spacing

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `@md:px-3` | 8 | 1 | [game-account-summary:73](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L73) |
| `@min-[27rem]:p-0` | 1 | 1 | [downloads:21](../../resources/views/themes/main/partials/content/downloads.blade.php#L21) |
| `@min-[27rem]:px-4` | 3 | 1 | [downloads:22](../../resources/views/themes/main/partials/content/downloads.blade.php#L22) |
| `@min-[27rem]:py-4` | 3 | 1 | [downloads:22](../../resources/views/themes/main/partials/content/downloads.blade.php#L22) |
| `@sm:gap-3` | 1 | 1 | [death-history:11](../../resources/views/themes/main/partials/characters/death-history.blade.php#L11) |
| `@sm:gap-5` | 3 | 2 | [profile:8](../../resources/views/components/character/profile.blade.php#L8), [ban:13](../../resources/views/themes/main/pages/account/ban.blade.php#L13) |
| `@sm:mx-6` | 1 | 1 | [profile:78](../../resources/views/components/character/profile.blade.php#L78) |
| `@sm:p-6` | 4 | 2 | [profile:8](../../resources/views/components/character/profile.blade.php#L8), [ban:12](../../resources/views/themes/main/pages/account/ban.blade.php#L12) |
| `@sm:px-4` | 1 | 1 | [death-history:11](../../resources/views/themes/main/partials/characters/death-history.blade.php#L11) |
| `@sm:px-6` | 1 | 1 | [profile:88](../../resources/views/components/character/profile.blade.php#L88) |
| `file:mr-3` | 1 | 1 | [image-upload:8](../../resources/views/components/forms/image-upload.blade.php#L8) |
| `file:mr-4` | 2 | 2 | [account-support-ticket-thread:200](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L200), [support-ticket-form:179](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L179) |
| `file:px-3` | 1 | 1 | [image-upload:8](../../resources/views/components/forms/image-upload.blade.php#L8) |
| `file:px-4` | 2 | 2 | [account-support-ticket-thread:201](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L201), [support-ticket-form:180](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L180) |
| `file:py-2` | 3 | 3 | [image-upload:8](../../resources/views/components/forms/image-upload.blade.php#L8), [account-support-ticket-thread:201](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L201) |
| `first:pt-0` | 1 | 1 | [homepage-news-list:18](../../resources/views/livewire/public/content/homepage-news-list.blade.php#L18) |
| `gap-1` | 7 | 7 | [rent-status:24](../../resources/views/components/house/rent-status.blade.php#L24), [homepage-news-list:20](../../resources/views/livewire/public/content/homepage-news-list.blade.php#L20) |
| `gap-1.5` | 1 | 1 | [profile:52](../../resources/views/components/character/profile.blade.php#L52) |
| `gap-2` | 40 | 26 | [profile:39](../../resources/views/components/character/profile.blade.php#L39), [recruitment-mode:14](../../resources/views/components/guild/recruitment-mode.blade.php#L14) |
| `gap-3` | 111 | 52 | [profile:8](../../resources/views/components/character/profile.blade.php#L8), [confirmation-dialog:11](../../resources/views/components/forms/confirmation-dialog.blade.php#L11) |
| `gap-4` | 50 | 29 | [profile:25](../../resources/views/components/house/profile.blade.php#L25), [agreement-acceptance-form:161](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L161) |
| `gap-5` | 5 | 4 | [public-two-factor-manager:41](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L41), [support-ticket-form:46](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L46) |
| `gap-x-2` | 3 | 2 | [invitation-target:3](../../resources/views/components/guild/invitation-target.blade.php#L3), [account-houses:15](../../resources/views/livewire/public/game-house/account-houses.blade.php#L15) |
| `gap-x-2.5` | 1 | 1 | [downloads:35](../../resources/views/themes/main/partials/content/downloads.blade.php#L35) |
| `gap-x-4` | 4 | 3 | [account-house-bids:53](../../resources/views/livewire/public/game-house/account-house-bids.blade.php#L53), [game-account-summary:17](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L17) |
| `gap-x-6` | 1 | 1 | [ban:42](../../resources/views/themes/main/pages/account/ban.blade.php#L42) |
| `gap-y-1` | 6 | 5 | [invitation-target:3](../../resources/views/components/guild/invitation-target.blade.php#L3), [account-house-bids:53](../../resources/views/livewire/public/game-house/account-house-bids.blade.php#L53) |
| `gap-y-2` | 2 | 2 | [game-account-summary:17](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L17), [footer:5](../../resources/views/themes/main/partials/footer.blade.php#L5) |
| `gap-y-5` | 1 | 1 | [ban:42](../../resources/views/themes/main/pages/account/ban.blade.php#L42) |
| `lg:gap-3` | 2 | 1 | [sticky-topbar:4](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L4) |
| `lg:gap-6` | 1 | 1 | [support-ticket-form:113](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L113) |
| `lg:mt-0` | 1 | 1 | [support-ticket-form:123](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L123) |
| `lg:mt-3` | 1 | 1 | [header:15](../../resources/views/themes/main/partials/header.blade.php#L15) |
| `lg:pb-0` | 1 | 1 | [app:33](../../resources/views/themes/main/layouts/app.blade.php#L33) |
| `lg:px-4` | 1 | 1 | [sticky-topbar:4](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L4) |
| `lg:py-3` | 1 | 1 | [sticky-topbar:4](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L4) |
| `lg:py-8` | 1 | 1 | [header:4](../../resources/views/themes/main/partials/header.blade.php#L4) |
| `m-auto` | 11 | 11 | [confirmation-dialog:6](../../resources/views/components/forms/confirmation-dialog.blade.php#L6), [gallery-viewer:4](../../resources/views/components/gallery-viewer.blade.php#L4) |
| `mb-1` | 1 | 1 | [confirm:38](../../resources/views/themes/main/pages/account/password/confirm.blade.php#L38) |
| `mb-2` | 7 | 6 | [recruitment-mode:28](../../resources/views/components/guild/recruitment-mode.blade.php#L28), [war-card:39](../../resources/views/components/guild/war-card.blade.php#L39) |
| `mb-3` | 7 | 6 | [create-character-form:41](../../resources/views/livewire/public/account/create-character-form.blade.php#L41), [account-guilds:10](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L10) |
| `mb-4` | 15 | 9 | [profile:77](../../resources/views/components/character/profile.blade.php#L77), [profile-form:15](../../resources/views/livewire/public/account/profile-form.blade.php#L15) |
| `mb-5` | 3 | 3 | [guild-profile:13](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L13), [preview:2](../../resources/views/themes/main/pages/agreements/preview.blade.php#L2) |
| `mb-6` | 2 | 1 | [support-ticket-form:17](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L17) |
| `ml-2` | 6 | 5 | [war-card:87](../../resources/views/components/guild/war-card.blade.php#L87), [character-online:28](../../resources/views/livewire/public/game-character/character-online.blade.php#L28) |
| `ml-3` | 1 | 1 | [topbar-links:17](../../resources/views/themes/main/partials/topbar-links.blade.php#L17) |
| `ml-auto` | 6 | 5 | [war-status:6](../../resources/views/components/guild/war-status.blade.php#L6), [account-houses:39](../../resources/views/livewire/public/game-house/account-houses.blade.php#L39) |
| `mr-1` | 1 | 1 | [war-card:10](../../resources/views/components/guild/war-card.blade.php#L10) |
| `mt-0.5` | 2 | 2 | [profile:79](../../resources/views/components/character/profile.blade.php#L79), [status-message:15](../../resources/views/components/forms/status-message.blade.php#L15) |
| `mt-1` | 69 | 28 | [profile:36](../../resources/views/components/character/profile.blade.php#L36), [recruitment-mode:34](../../resources/views/components/guild/recruitment-mode.blade.php#L34) |
| `mt-2` | 148 | 37 | [searchable-option-picker:31](../../resources/views/components/forms/searchable-option-picker.blade.php#L31), [war-card:60](../../resources/views/components/guild/war-card.blade.php#L60) |
| `mt-3` | 23 | 20 | [profile:39](../../resources/views/components/character/profile.blade.php#L39), [feedback:9](../../resources/views/components/guild/feedback.blade.php#L9) |
| `mt-4` | 53 | 20 | [agreement-acceptance-form:65](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L65), [pending-game-account-activation-form:11](../../resources/views/livewire/public/account/pending-game-account-activation-form.blade.php#L11) |
| `mt-5` | 7 | 6 | [profile:25](../../resources/views/components/house/profile.blade.php#L25), [security-recovery-key-form:176](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L176) |
| `mt-6` | 21 | 15 | [profile-form:33](../../resources/views/livewire/public/account/profile-form.blade.php#L33), [email-verification-resend-form:19](../../resources/views/livewire/public/auth/email-verification-resend-form.blade.php#L19) |
| `mt-8` | 1 | 1 | [back-link:5](../../resources/views/themes/main/partials/content/back-link.blade.php#L5) |
| `mx-1` | 1 | 1 | [war-card:44](../../resources/views/components/guild/war-card.blade.php#L44) |
| `mx-4` | 1 | 1 | [profile:77](../../resources/views/components/character/profile.blade.php#L77) |
| `mx-auto` | 10 | 10 | [gallery-viewer:19](../../resources/views/components/gallery-viewer.blade.php#L19), [guild-members:41](../../resources/views/livewire/public/game-guild/guild-members.blade.php#L41) |
| `p-1` | 1 | 1 | [mobile-navigation:21](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L21) |
| `p-2` | 9 | 8 | [image-upload:7](../../resources/views/components/forms/image-upload.blade.php#L7), [public-two-factor-manager:20](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L20) |
| `p-3` | 95 | 32 | [profile:65](../../resources/views/components/character/profile.blade.php#L65), [admission-result:4](../../resources/views/components/guild/admission-result.blade.php#L4) |
| `p-4` | 172 | 78 | [profile:8](../../resources/views/components/character/profile.blade.php#L8), [status-message:9](../../resources/views/components/forms/status-message.blade.php#L9) |
| `p-5` | 30 | 23 | [confirmation-dialog:7](../../resources/views/components/forms/confirmation-dialog.blade.php#L7), [character-image-form:14](../../resources/views/livewire/public/account/character-image-form.blade.php#L14) |
| `p-8` | 1 | 1 | [guild-war-list:22](../../resources/views/livewire/public/game-guild/guild-war-list.blade.php#L22) |
| `pb-16` | 2 | 2 | [app:33](../../resources/views/themes/main/layouts/app.blade.php#L33), [mobile-navigation:18](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L18) |
| `pb-2` | 3 | 2 | [game-account-summary:240](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L240), [mobile-navigation:28](../../resources/views/themes/main/partials/mobile-navigation.blade.php#L28) |
| `pb-3` | 1 | 1 | [gallery-viewer:5](../../resources/views/components/gallery-viewer.blade.php#L5) |
| `pb-4` | 2 | 1 | [ban:50](../../resources/views/themes/main/pages/account/ban.blade.php#L50) |
| `pl-2` | 1 | 1 | [topbar-links:17](../../resources/views/themes/main/partials/topbar-links.blade.php#L17) |
| `pl-4` | 1 | 1 | [online-chart:36](../../resources/views/themes/main/partials/characters/online-chart.blade.php#L36) |
| `pr-2` | 2 | 2 | [account-guilds:16](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L16), [account-house-bids:7](../../resources/views/livewire/public/game-house/account-house-bids.blade.php#L7) |
| `pr-4` | 28 | 1 | [security:76](../../resources/views/themes/main/pages/account/security.blade.php#L76) |
| `ps-3` | 1 | 1 | [navigation-links:9](../../resources/views/themes/main/partials/navigation-links.blade.php#L9) |
| `pt-3` | 2 | 2 | [guild-profile:57](../../resources/views/livewire/public/game-guild/guild-profile.blade.php#L57), [account-house-bids:20](../../resources/views/livewire/public/game-house/account-house-bids.blade.php#L20) |
| `pt-4` | 6 | 5 | [homepage-news-list:18](../../resources/views/livewire/public/content/homepage-news-list.blade.php#L18), [house-auction-panel:28](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L28) |
| `px-1.5` | 1 | 1 | [downloads:36](../../resources/views/themes/main/partials/content/downloads.blade.php#L36) |
| `px-2` | 28 | 14 | [profile:40](../../resources/views/components/character/profile.blade.php#L40), [gallery-viewer:10](../../resources/views/components/gallery-viewer.blade.php#L10) |
| `px-2.5` | 5 | 4 | [war-card:21](../../resources/views/components/guild/war-card.blade.php#L21), [game-account-summary:22](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L22) |
| `px-3` | 144 | 54 | [profile:78](../../resources/views/components/character/profile.blade.php#L78), [searchable-option-picker:31](../../resources/views/components/forms/searchable-option-picker.blade.php#L31) |
| `px-4` | 113 | 52 | [profile:88](../../resources/views/components/character/profile.blade.php#L88), [primary-button:4](../../resources/views/components/forms/primary-button.blade.php#L4) |
| `px-5` | 3 | 3 | [create-character-form:158](../../resources/views/livewire/public/account/create-character-form.blade.php#L158), [character-search:29](../../resources/views/livewire/public/game-character/character-search.blade.php#L29) |
| `px-6` | 1 | 1 | [create-character-form:166](../../resources/views/livewire/public/account/create-character-form.blade.php#L166) |
| `py-0.5` | 8 | 7 | [profile:45](../../resources/views/components/character/profile.blade.php#L45), [war-side-badge:3](../../resources/views/components/guild/war-side-badge.blade.php#L3) |
| `py-1` | 26 | 15 | [profile:40](../../resources/views/components/character/profile.blade.php#L40), [war-card:21](../../resources/views/components/guild/war-card.blade.php#L21) |
| `py-1.5` | 1 | 1 | [account-support-ticket-thread:93](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L93) |
| `py-2` | 184 | 53 | [profile:78](../../resources/views/components/character/profile.blade.php#L78), [primary-button:4](../../resources/views/components/forms/primary-button.blade.php#L4) |
| `py-2.5` | 7 | 4 | [ban:83](../../resources/views/themes/main/pages/account/ban.blade.php#L83), [downloads:8](../../resources/views/themes/main/partials/content/downloads.blade.php#L8) |
| `py-3` | 56 | 12 | [war-card:6](../../resources/views/components/guild/war-card.blade.php#L6), [create-character-form:30](../../resources/views/livewire/public/account/create-character-form.blade.php#L30) |
| `py-4` | 3 | 3 | [profile:88](../../resources/views/components/character/profile.blade.php#L88), [create-character-form:158](../../resources/views/livewire/public/account/create-character-form.blade.php#L158) |
| `py-5` | 3 | 3 | [war-card:34](../../resources/views/components/guild/war-card.blade.php#L34), [index:5](../../resources/views/themes/main/pages/gallery/index.blade.php#L5) |
| `py-6` | 3 | 3 | [house-catalog:93](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L93), [app:43](../../resources/views/themes/main/layouts/app.blade.php#L43) |
| `py-8` | 3 | 3 | [character-highscores:86](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L86), [character-online:58](../../resources/views/livewire/public/game-character/character-online.blade.php#L58) |
| `sm:gap-5` | 1 | 1 | [war-card:34](../../resources/views/components/guild/war-card.blade.php#L34) |
| `sm:p-5` | 3 | 3 | [house-auction-panel:8](../../resources/views/livewire/public/game-house/house-auction-panel.blade.php#L8), [main-content:3](../../resources/views/themes/main/layouts/main-content.blade.php#L3) |
| `sm:p-6` | 14 | 13 | [confirmation-dialog:8](../../resources/views/components/forms/confirmation-dialog.blade.php#L8), [profile:3](../../resources/views/components/house/profile.blade.php#L3) |
| `sm:pb-6` | 1 | 1 | [gallery-viewer:5](../../resources/views/components/gallery-viewer.blade.php#L5) |
| `sm:px-5` | 1 | 1 | [war-card:34](../../resources/views/components/guild/war-card.blade.php#L34) |
| `sm:px-6` | 2 | 2 | [gallery-viewer:5](../../resources/views/components/gallery-viewer.blade.php#L5), [create-character-form:159](../../resources/views/livewire/public/account/create-character-form.blade.php#L159) |
| `space-y-1` | 19 | 8 | [war-card:74](../../resources/views/components/guild/war-card.blade.php#L74), [account-guilds:93](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L93) |
| `space-y-2` | 60 | 27 | [profile:64](../../resources/views/components/character/profile.blade.php#L64), [image-upload:4](../../resources/views/components/forms/image-upload.blade.php#L4) |
| `space-y-3` | 42 | 30 | [profile:124](../../resources/views/components/character/profile.blade.php#L124), [image-upload:3](../../resources/views/components/forms/image-upload.blade.php#L3) |
| `space-y-4` | 41 | 32 | [description-fields:3](../../resources/views/components/guild/description-fields.blade.php#L3), [create-character-form:4](../../resources/views/livewire/public/account/create-character-form.blade.php#L4) |
| `space-y-5` | 35 | 32 | [confirmation-dialog:10](../../resources/views/components/forms/confirmation-dialog.blade.php#L10), [agreement-acceptance-form:19](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L19) |
| `space-y-6` | 59 | 59 | [agreement-acceptance-form:9](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L9), [agreement-preference-form:7](../../resources/views/livewire/public/account/agreement-preference-form.blade.php#L7) |
| `space-y-7` | 1 | 1 | [create-character-form:14](../../resources/views/livewire/public/account/create-character-form.blade.php#L14) |
| `space-y-8` | 1 | 1 | [ban:5](../../resources/views/themes/main/pages/account/ban.blade.php#L5) |

## Typography and text flow

| Token | Lines | Views | Example sources |
| --- | ---: | ---: | --- |
| `@min-[27rem]:text-right` | 1 | 1 | [downloads:48](../../resources/views/themes/main/partials/content/downloads.blade.php#L48) |
| `@sm:text-4xl` | 1 | 1 | [profile:36](../../resources/views/components/character/profile.blade.php#L36) |
| `antialiased` | 1 | 1 | [app:32](../../resources/views/themes/main/layouts/app.blade.php#L32) |
| `break-all` | 1 | 1 | [public-two-factor-manager:49](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L49) |
| `break-words` | 9 | 5 | [create-character-form:89](../../resources/views/livewire/public/account/create-character-form.blade.php#L89), [delete-character-form:3](../../resources/views/livewire/public/account/delete-character-form.blade.php#L3) |
| `decoration-dotted` | 1 | 1 | [war-status:11](../../resources/views/components/guild/war-status.blade.php#L11) |
| `file:font-semibold` | 2 | 2 | [account-support-ticket-thread:201](../../resources/views/livewire/public/support/account-support-ticket-thread.blade.php#L201), [support-ticket-form:180](../../resources/views/livewire/public/support/support-ticket-form.blade.php#L180) |
| `focus-visible:underline` | 1 | 1 | [gallery-sidebar:3](../../resources/views/themes/main/partials/gallery-sidebar.blade.php#L3) |
| `font-bold` | 15 | 11 | [profile:36](../../resources/views/components/character/profile.blade.php#L36), [war-card:42](../../resources/views/components/guild/war-card.blade.php#L42) |
| `font-medium` | 70 | 31 | [profile:90](../../resources/views/components/character/profile.blade.php#L90), [gallery-viewer:10](../../resources/views/components/gallery-viewer.blade.php#L10) |
| `font-mono` | 5 | 5 | [public-two-factor-manager:18](../../resources/views/livewire/public/account/public-two-factor-manager.blade.php#L18), [security-recovery-key-form:83](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L83) |
| `font-normal` | 9 | 5 | [profile:39](../../resources/views/components/house/profile.blade.php#L39), [account-house-warnings:13](../../resources/views/livewire/public/game-house/account-house-warnings.blade.php#L13) |
| `font-semibold` | 329 | 97 | [profile:33](../../resources/views/components/character/profile.blade.php#L33), [confirmation-dialog:12](../../resources/views/components/forms/confirmation-dialog.blade.php#L12) |
| `hover:no-underline` | 1 | 1 | [announcement:26](../../resources/views/themes/main/partials/announcement.blade.php#L26) |
| `hover:underline` | 2 | 2 | [gallery-sidebar:3](../../resources/views/themes/main/partials/gallery-sidebar.blade.php#L3), [sticky-topbar:22](../../resources/views/themes/main/partials/sticky-topbar.blade.php#L22) |
| `leading-5` | 4 | 2 | [game-account-summary:110](../../resources/views/themes/main/partials/account/game-account-summary.blade.php#L110), [downloads:25](../../resources/views/themes/main/partials/content/downloads.blade.php#L25) |
| `leading-6` | 29 | 23 | [image-upload:10](../../resources/views/components/forms/image-upload.blade.php#L10), [status-message:9](../../resources/views/components/forms/status-message.blade.php#L9) |
| `leading-7` | 20 | 10 | [create-character-form:5](../../resources/views/livewire/public/account/create-character-form.blade.php#L5), [delete-character-form:4](../../resources/views/livewire/public/account/delete-character-form.blade.php#L4) |
| `leading-relaxed` | 1 | 1 | [war-card:60](../../resources/views/components/guild/war-card.blade.php#L60) |
| `leading-snug` | 1 | 1 | [ban:23](../../resources/views/themes/main/pages/account/ban.blade.php#L23) |
| `leading-tight` | 1 | 1 | [profile:36](../../resources/views/components/character/profile.blade.php#L36) |
| `lg:text-5xl` | 1 | 1 | [header:15](../../resources/views/themes/main/partials/header.blade.php#L15) |
| `line-clamp-2` | 1 | 1 | [index:24](../../resources/views/themes/main/pages/gallery/index.blade.php#L24) |
| `line-clamp-3` | 1 | 1 | [guild-catalog:37](../../resources/views/livewire/public/game-guild/guild-catalog.blade.php#L37) |
| `no-underline` | 2 | 2 | [war-card:66](../../resources/views/components/guild/war-card.blade.php#L66), [war-participant:5](../../resources/views/components/guild/war-participant.blade.php#L5) |
| `sm:text-4xl` | 1 | 1 | [war-card:42](../../resources/views/components/guild/war-card.blade.php#L42) |
| `sm:text-5xl` | 1 | 1 | [header:17](../../resources/views/themes/main/partials/header.blade.php#L17) |
| `sm:text-lg` | 2 | 1 | [war-card:54](../../resources/views/components/guild/war-card.blade.php#L54) |
| `sm:text-right` | 1 | 1 | [account-support-ticket-list:40](../../resources/views/livewire/public/support/account-support-ticket-list.blade.php#L40) |
| `sm:text-xs` | 2 | 1 | [war-card:39](../../resources/views/components/guild/war-card.blade.php#L39) |
| `tabular-nums` | 22 | 12 | [profile:91](../../resources/views/components/character/profile.blade.php#L91), [war-card:30](../../resources/views/components/guild/war-card.blade.php#L30) |
| `text-2xl` | 8 | 7 | [profile:36](../../resources/views/components/character/profile.blade.php#L36), [profile:6](../../resources/views/components/house/profile.blade.php#L6) |
| `text-3xl` | 4 | 4 | [war-card:42](../../resources/views/components/guild/war-card.blade.php#L42), [album:7](../../resources/views/themes/main/pages/gallery/album.blade.php#L7) |
| `text-4xl` | 1 | 1 | [header:17](../../resources/views/themes/main/partials/header.blade.php#L17) |
| `text-[10px]` | 2 | 1 | [war-card:39](../../resources/views/components/guild/war-card.blade.php#L39) |
| `text-base` | 5 | 4 | [security-recovery-key-form:169](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L169), [account-support-ticket-list:28](../../resources/views/livewire/public/support/account-support-ticket-list.blade.php#L28) |
| `text-center` | 7 | 6 | [war-card:38](../../resources/views/components/guild/war-card.blade.php#L38), [character-highscores:86](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L86) |
| `text-left` | 25 | 18 | [searchable-option-picker:51](../../resources/views/components/forms/searchable-option-picker.blade.php#L51), [war-status:11](../../resources/views/components/guild/war-status.blade.php#L11) |
| `text-lg` | 15 | 12 | [profile:125](../../resources/views/components/character/profile.blade.php#L125), [agreement-acceptance-form:163](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L163) |
| `text-right` | 24 | 8 | [security-recovery-key-form:5](../../resources/views/livewire/public/account/security-recovery-key-form.blade.php#L5), [character-highscores:67](../../resources/views/livewire/public/game-character/character-highscores.blade.php#L67) |
| `text-sm` | 569 | 118 | [profile:40](../../resources/views/components/character/profile.blade.php#L40), [image-upload:4](../../resources/views/components/forms/image-upload.blade.php#L4) |
| `text-xl` | 16 | 15 | [profile:130](../../resources/views/components/character/profile.blade.php#L130), [confirmation-dialog:12](../../resources/views/components/forms/confirmation-dialog.blade.php#L12) |
| `text-xs` | 176 | 59 | [profile:33](../../resources/views/components/character/profile.blade.php#L33), [searchable-option-picker:59](../../resources/views/components/forms/searchable-option-picker.blade.php#L59) |
| `tracking-wide` | 59 | 28 | [war-card:39](../../resources/views/components/guild/war-card.blade.php#L39), [agreement-acceptance-form:29](../../resources/views/livewire/public/account/agreement-acceptance-form.blade.php#L29) |
| `tracking-wider` | 1 | 1 | [create-character-form:98](../../resources/views/livewire/public/account/create-character-form.blade.php#L98) |
| `tracking-widest` | 2 | 2 | [profile:33](../../resources/views/components/character/profile.blade.php#L33), [profile:4](../../resources/views/components/house/profile.blade.php#L4) |
| `truncate` | 10 | 6 | [gallery-viewer:7](../../resources/views/components/gallery-viewer.blade.php#L7), [account-guilds:22](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L22) |
| `underline` | 20 | 12 | [war-status:11](../../resources/views/components/guild/war-status.blade.php#L11), [login-form:25](../../resources/views/livewire/public/auth/login-form.blade.php#L25) |
| `underline-offset-2` | 7 | 6 | [character-online:50](../../resources/views/livewire/public/game-character/character-online.blade.php#L50), [guild-war-profile:30](../../resources/views/livewire/public/game-guild/guild-war-profile.blade.php#L30) |
| `underline-offset-4` | 1 | 1 | [war-status:11](../../resources/views/components/guild/war-status.blade.php#L11) |
| `uppercase` | 68 | 35 | [profile:33](../../resources/views/components/character/profile.blade.php#L33), [war-card:39](../../resources/views/components/guild/war-card.blade.php#L39) |
| `whitespace-nowrap` | 8 | 4 | [war-card:42](../../resources/views/components/guild/war-card.blade.php#L42), [house-catalog:88](../../resources/views/livewire/public/game-house/house-catalog.blade.php#L88) |
| `whitespace-pre-line` | 10 | 9 | [create-character-form:127](../../resources/views/livewire/public/account/create-character-form.blade.php#L127), [account-guilds:121](../../resources/views/livewire/public/game-guild/account-guilds.blade.php#L121) |
| `whitespace-pre-wrap` | 3 | 3 | [guild-management:8](../../resources/views/livewire/public/game-guild/guild-management.blade.php#L8), [ban:47](../../resources/views/themes/main/pages/account/ban.blade.php#L47) |
| `wrap-anywhere` | 88 | 33 | [profile:36](../../resources/views/components/character/profile.blade.php#L36), [status-message:26](../../resources/views/components/forms/status-message.blade.php#L26) |

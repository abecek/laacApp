# Functional Testing Scenarios

This document tracks manual functional scenarios that require controlled infrastructure failures or behavior that is
more useful to verify through the browser than through the normal automated suite. Run these scenarios only in a local
development environment.

## Email Change Delivery Failures

### 1. Mail failure during Recovery Key email change

#### Purpose

Verify that a failed Recovery Key email-change attempt does not change the account identity, does not leave an
undeliverable request active, and restores a valid pending request that the failed recovery attempt temporarily
superseded.

#### Preparation

1. Start the application and Mailpit.
2. Use an active, verified public account with a valid Recovery Key.
3. Ensure standard email change is enabled.
4. While logged in, request a standard email change to address A.
5. In Mailpit, save the confirmation URL sent to address A, but do not confirm it.
6. Verify on `/account` that address A is shown as a pending change.
7. Log out.

#### Steps

1. Stop only Mailpit:

   ```bash
   bin/stopall mailpit
   ```

2. Open `/recovery-key/change-email`.
3. Submit the valid Recovery Key and a different address B.
4. Start Mailpit again:

   ```bash
   bin/start mailpit
   ```

5. Use the previously saved confirmation URL for address A.

#### Expected result

- The Recovery Key form reports that the change could not be requested at this time.
- The current account email is never changed to address B.
- The failed Recovery Key request is cancelled and its confirmation link cannot be used, even if one message was
  partially delivered before the SMTP failure.
- The earlier standard request for address A is restored to `pending`.
- The saved confirmation URL for address A remains usable after Mailpit is restarted.
- Confirming address A changes and verifies the email normally.
- `storage/logs/accounts.log` contains `public_user.email_change_notification_failed` with request metadata, but does
  not contain either email address, the Recovery Key, or URL tokens.

#### Cleanup

Confirm that Mailpit is running before continuing with other email tests. A failed attempt still counts toward the
configured Recovery Key rate limits.

### 2. Completion-notification failure after email confirmation

#### Purpose

Verify that failure of the old- and new-mailbox completion notices does not roll back an email change that has already
been confirmed and committed.

#### Preparation

1. Start the application and Mailpit.
2. Request either a standard or Recovery Key email change.
3. In Mailpit, open the new-mailbox confirmation URL to display the confirmation page.
4. Do not submit the confirmation form yet.

#### Steps

1. Stop only Mailpit:

   ```bash
   bin/stopall mailpit
   ```

2. Submit the already-open confirmation form.
3. Start Mailpit again:

   ```bash
   bin/start mailpit
   ```

4. Try to access `/account`.
5. Log in using the old email, then using the new email.
6. Reopen or resubmit the original confirmation URL.

#### Expected result

- The confirmation page reports that the account email was changed and verified despite the SMTP failure.
- The request has status `confirmed`; it is not returned to `pending` or marked as failed.
- The account contains the new verified email.
- The confirming account session is logged out immediately.
- Any other existing public sessions are logged out on their next request.
- Login using the old email fails and login using the new email succeeds.
- Active email-verification, password-reset, and password-change tokens created before confirmation are revoked.
- Reusing the confirmation URL does not perform another change.
- Missing completion notices do not result in duplicate requests or another identity mutation.
- `storage/logs/accounts.log` contains `public_user.email_change_notification_failed` without mailbox addresses or
  one-time tokens.

#### Cleanup

Confirm that Mailpit is running before testing other notification flows.

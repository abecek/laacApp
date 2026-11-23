# Rent for houses and guild houses

Server administrators decide whether rent and premium requirements apply and how long payment
protection lasts.

## How much rent costs

When rent is enabled, the game automatically takes payment from the owning character's bank account
at regular intervals. For a guild house, payment comes from the current guild leader's bank account.
The **Rent** field on the house page shows the amount due each period. Each house can have its own
rate. A rate of zero means there is no rent to pay.

The **My Houses** section of **My Account** shows the amount and next due date for each house.
When signed in, you can also see the date on the page for a house your character owns. For a guild
house, the current leader's account can see the next regular due date. Signed-in guild members
can see whether rent is overdue on both the house page and the guild's **Guild houses** list.
Only the current paying account can submit a payment. All deadlines are shown in UTC.

## When rent is due

Make sure the character's bank account covers the full amount by the due date. The game can collect
rent while the character is online or offline. If the character is online when payment succeeds,
the game sends a message with the house name, the amount taken, and the next due date.

Once a bill is issued, its amount stays fixed until the bill is settled. A rate change applies
to the next bill, so an overdue balance can differ from the amount shown under **Rent**. A change to
how often rent is collected leaves the current due date in place. After a successful payment, the
game sets the next due date using the interval in effect when that payment was requested.

## When your bank balance is too low

1. When the game confirms there is not enough gold to pay the rent, **My Account** shows the overdue
   amount and the next attempt or the end of payment protection. Look for **House ownership warnings**
   above **Identity** and **Security**.
2. If the paying character is online, the game sends a system message. For a guild house, the
   warning also appears in guild chat, even when the paying character is offline. If rent emails are enabled,
   LAAC sends an email after each confirmed insufficient-funds rejection to the verified email address
   linked to that character's account. The server sets how many regular in-game warnings you can receive and
   how often it retries collection. If in-game warnings are enabled, the final failed attempt is also announced.
3. Deposit enough gold for the next attempt, or select **Pay overdue rent** before protection ends.
   The server checks the outcome of any payment requested in time before deciding whether to take
   back the house. While rent is overdue, the house cannot be listed for sale.

A connection problem can delay confirmation. It does not count as a failed attempt or trigger
an insufficient funds email.

## When payment protection ends

**Private house.** If rent is still unpaid after all collection attempts have failed and the
protection period has ended, the server takes back the house. The game moves the former owner's
items to their depot or inbox, depending on the game version. Once the game confirms the transfer
and the change of ownership, the house becomes available on the primary market again. The former
owner gets a message if their character is online. If rent emails are enabled, LAAC also sends
a confirmation to their verified email address, even if the character is offline.

**Guild house.** If all attempts fail and protection ends, an administrator reviews the case.
The game informs the online leader and posts a message in guild chat when the review begins.
If rent emails are enabled, the current leader and vice-leaders receive an email at their verified
LAAC addresses. The administrator can give the guild more time to pay, cancel the overdue bill,
or take back the house. If the administrator takes it back, the game delivers movable items to the
current leader's depot or inbox and returns the house to the primary market. When the game
confirms repossession, the leader and vice-leaders receive an email if house emails are enabled.
If the guild changes leaders
while rent is overdue, the bill stays with the house and the new leader becomes responsible for
the next attempt. The server first checks the result of any pending payment from the former
leader's bank account.

## Premium and account bans

A server can require an active premium subscription on your account to keep a **private house**. If it expires while this
requirement is enabled, **My Account** and the house page show the protection deadline to
the owner. The owner also receives a message if online when the check runs and an email if
house emails are enabled. Reminders continue during the protection period while premium is
inactive. Renewing premium closes the case. If premium is still inactive after protection
ends, the server can take back the house and return it to the primary market.

If a guild house leader has no active premium, the leader sees the deadline in **My Account**.
Guild members can also see the warning on the house and guild pages. The leader receives a
message when online, the guild chat gets a notice, and the leader and vice-leaders receive email
if house emails are enabled. These notices repeat while the protection period is active.

If the current leader still has no premium at the deadline, the house goes to administrator review.
The leader and guild are notified again. Rent is still due and follows its normal schedule. Renewing
premium closes the premium review. A leadership transfer closes the old leader's review and starts
a new protection period if the new leader is also without premium. An administrator may extend the
period, close the case, or take the house back. If the house returns to the primary market, movable
items go to the current leader. When the game confirms repossession, the leader and vice-leaders
receive an email if house emails are enabled.

A permanent game account ban can start a separate protection period for a private house.
Lifting the ban or changing it to a temporary ban closes that case. If you lose premium
while you also owe rent, you need to resolve both issues.

## When a house requires administrator verification

You may see **Administrator verification required**, for example if a guild was deleted outside
the portal. Rent and sales are paused while the administrator reviews the house. If access is
temporarily blocked, characters inside the house are moved outside the entrance or to the temple
if the entrance is unavailable. The same applies when a character logs in inside the house.
The owner, items, and guest lists are preserved during the hold. Normal access rules resume
once the hold is lifted.

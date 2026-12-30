# Live access to customer environments

How developer and technician access to a live customer server is controlled, and what HUB does
and does not enforce today.

## Process in HUB

1. **Request** (`access.request`: technical, support). Customer, branch, target installation,
   environment, reason, scope, duration and technician. It can start from a ticket, which is then
   linked. Approvers get an email.
2. **Decision** (`access.approve`: admin only by default). The approver cannot be the requester or
   the technician, and must enter their password. They can grant less time than asked, or reject
   with a reason. The requester and the technician get an email with the decision.
3. **Session**. Only the named technician can press *Start session*, and only inside the approved
   window. Access ends at the approved time (`access:expire` runs every minute), when the session
   is closed, or when an approver revokes it.
4. **Close**. The technician records the work performed, actions taken, outcome and any
   follow-up. If the window expired or was revoked first, the summary is still owed and the
   request stays on the *Open* list marked "Work summary missing".

Every step is in the request's audit trail (activity log `access`) with user, time and IP.
Requests have no edit or delete action; the fields set by a decision cannot be changed afterwards.

## What HUB does not do yet

- **Network access is granted by hand.** Developers reach customer servers over Tailscale. HUB
  records the approval and the window; someone with Tailscale admin rights still has to grant
  and remove the access. Removing it promptly after *Close*, *Revoke* or expiry matters.
- **Automating it is feasible**: the Tailscale API can add a device or user to an ACL group, or
  share a single machine, with an expiry, and remove it again. HUB would call it on *Start
  session* and on close, revoke or expiry. This needs a Tailscale API key stored on the HUB
  server and a decision on the ACL layout per customer.
- **MFA**: approval asks for the approver's password again. Two-factor login for HUB itself is
  not built yet; Laravel Fortify's TOTP support is the usual way to add it.
- **Session recording / PAM**: not built. Options, from least to most effort: Tailscale SSH with
  session recording (Linux servers only, needs a recorder node); a bastion host that records
  RDP/SSH (for example Apache Guacamole) placed in front of customer servers; or a commercial PAM
  product. Recording screens at customer sites also needs the customer's agreement and must
  respect local privacy law.
- **Audit protection**: the activity log is a normal database table. Staff screens cannot edit or
  delete it, but a database administrator can. For stronger protection, ship the log to
  write-once storage or a separate log server.

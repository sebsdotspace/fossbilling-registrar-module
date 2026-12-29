# Netim for FOSSBilling — Seb's Space fork

This community-maintained fork of [Netim’s official registrar adapter](https://github.com/netim-com/fossbilling-registrar-module) lets you test Netim with two FOSSBilling extensions before the changes are contributed upstream.

- [TLD Import](https://git.sebs.space/sebs-space/fossbilling-domainimport) discovers the suffixes available to your reseller account and imports registry settings and registrant fields for review.
- [Domain Pricing Sync](https://git.sebs.space/sebs-space/fossbilling-domainpricing-sync) uses your Netim account prices to update selling prices for existing TLDs.

The fork also keeps separate live and sandbox credentials. It retains the original adapter’s domain registration, transfer, renewal, contact, privacy, registrar lock and nameserver features.

## Installation

1. Download the [latest release](https://git.sebs.space/sebs-space/fossbilling-netim/releases) and extract it locally.
2. Back up any existing Netim adapter. Copy the contents of the archive’s `library/` directory into the FOSSBilling `library/` directory, preserving the folder structure. This fork uses the same adapter name and files as the official version.
3. In **Domain registration**, open Netim’s settings. Enable **Test mode**, enter your Netim OT&E reseller credentials and save.
4. Install [Domain Pricing Sync](https://git.sebs.space/sebs-space/fossbilling-domainpricing-sync) before [TLD Import](https://git.sebs.space/sebs-space/fossbilling-domainimport). Skip these extensions if you only need the registrar adapter.

## Test the integration

Use a test FOSSBilling installation. Test mode selects Netim’s sandbox, but changes you apply to the local TLD catalogue and selling prices still take effect.

1. In TLD Import, select Netim and preview the available suffixes.
2. Select a few TLDs, including one with additional registrant requirements. Review the registration periods, transfer code settings and required fields before activating any TLD.
3. In Domain Pricing Sync, compare the quoted renewal prices for those TLDs with your sandbox account.

Displaying and validating additional fields at checkout requires a compatible FOSSBilling core. See [FOSSBilling PR #4790](https://github.com/FOSSBilling/FOSSBilling/pull/4790) and the [integration notes](NETIM-FIELDS.md).

## Live and sandbox accounts

Test mode uses the sandbox (OTE) reseller ID and password for both domain operations and pricing. With test mode off, the adapter uses the live credentials. Only the selected account is required.

Existing reseller fields are now labelled **Live**. If they contain test credentials, move them to the sandbox fields and replace or clear the live details before switching to live mode. The adapter never falls back to the other account.

## Pricing and registry settings

Each pricing request uses one `domainPriceList()` call for current account prices, including restoration fees. Only suffixes in that response are eligible. Previewing the full catalogue does not request individual TLD details.

For selected TLDs, the adapter reads registration periods, EPP requirements and grace periods from the [live XML list](https://www.netim.com/tld-list.xml) or the [OTE XML list](https://oteweb.netim.com/tld-list.xml). Suffixes missing from the list use sequential `domainTldInfo()` calls in the existing pricing session. Parsed XML and successful fallback settings are cached for seven days under `PATH_DATA/registrar/netim/terms/` with separate keys for each environment. The cache excludes prices and account credentials.

The adapter stops the request if more than 32 uncached SOAP lookups would be needed. This local safeguard limits traffic if the XML list is unavailable or incomplete. Successful lookups remain cached for the next attempt.

## Transfer codes for imported TLDs

FOSSBilling stores a single **Require transfer code** flag. In the default checkout, No still allows customers to enter a code after the transfer check. The flag cannot distinguish optional codes from unsupported codes.

Netim reports EPP support through `HasEppCode`. Only 1 sets the requirement to Yes. Other values, including 2 in the XML lists, leave it at No. This policy can require a code even when a registry accepts a transfer without one. Select No for those TLDs to allow customers to leave the field blank.

## Registrant fields for TLD Import

Both environments use the same published additional-fields archive. On the first request with `getTldPricing($tlds, true)` the adapter checks [Netim's release page](https://support.netim.com/en/docs/resellers/modules/domain-additional-fields) and downloads the current field archive. It needs PHP Zip, Intl and Tokenizer, outbound HTTPS and write access to FOSSBilling's data directory. It reads the definitions and English translations without executing downloaded PHP.

The adapter stores netim-fields.json and its lock file in `PATH_DATA/registrar/netim/` so they survive a FOSSBilling cache clear. A request for fields checks for updates after seven days. Only a new version requires another ZIP download. Version 2.14 also has a pinned SHA-256. Later releases rely on HTTPS, archive version checks and validation. A failed refresh retains the previous catalogue and delays retries for one hour.

Pricing sync skips the field catalogue entirely. TLD Import requests the converted definitions in `registration.additional_fields` for discovery and review. Without a usable file, pricing and imports continue without field definitions and the adapter logs a warning. A known ambiguous definition blocks only its own suffix. Missing translations are flagged for review.

The `netim-domain-` prefix represents Netim’s `|DOM` keys. Verify registrar submission before activating affected TLDs. See [integration notes](NETIM-FIELDS.md).

## Support and licence

Report issues with this fork to [Seb’s Space](https://git.sebs.space/sebs-space/fossbilling-netim/issues). For the original adapter, see [Netim’s FOSSBilling documentation](https://support.netim.com/en/docs/fossbilling).

Licensed under the [GNU General Public License v3.0](LICENSE).

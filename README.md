# About the registrar module
This module is the implementation of the domain name registrar extension for Netim in FOSSBilling application.
To learn more about FOSSBilling, see https://fossbilling.org/

This module is licensed under the GNU General Public License v3.0. See the LICENSE file for more information.

Online documentation: https://support.netim.com/en/docs/fossbilling

Technical Support: modules-support@netim.com

# Features

## Transfer codes for imported TLDs

FOSSBilling stores a single **Require transfer code** flag. In the default checkout, No still allows customers to enter a code after the transfer check. The flag cannot distinguish optional codes from unsupported codes.

Netim reports EPP support through `HasEppCode`. The adapter maps 1 to Yes and 0 or an unset value to No. This policy can require a code even when a registry accepts a transfer without one. Select No for those TLDs to allow customers to leave the field blank.


__Domain Management__
- Domain Registration
- Domain Transfer
- Domain Renewal
- Domain Registrar Lock
- Domain Whois privacy
- Support for AuthInfo Code (Domain Authorization Code)
- Faster availability check by Netim

__Contact Management__
- Update of contact information
- Full support of Latin character set (LATIN1 / LATIN-EXTA / LATIN-EXTB character sets)

__DNS Nameserver Management__
- Nameserver changes

# Testing
Our reseller service provides an OT&E platform so that all tests can be done before going live in production

# About NETIM
NETIM is an ICANN accredited registrar created in 2004.

It is a worldwide registrar with more than 1000 tlds available and a large network of accreditation.
In a highly competitive and fast-growing market, the NETIM values are transparency, honesty in ethics with a clear pricing policy and a quality based-service rewarded on TrustPilot. 

Website: https://www.netim.com

Technical Support:support@netim.com

Sales Support:sales@netim.com
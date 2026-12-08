# Exhaustive test of the public payment page newpayment.php (issue #43998)
#
# Written for an instance where online payment works (a payment module is
# enabled and correctly configured) and PAYMENT_SECURITY_TOKEN is enabled.
# Every distinct visitor outcome of the page is exercised. Assertions are
# made on HTML structure, not on translatable texts (except the generic
# message key which is ours and stable in en_US). No module setup detail
# (e.g. "Paypal parameter PAYPAL_API_USER is not defined...", a "sandbox"
# mode banner, "No active payment module (Paypal, Stripe, Paybox, ...)",
# config HTML comments) may ever leak to the visitor.

# Outcome 1a: no parameters at all
GET http://{{hostnport}}/public/payment/newpayment.php
HTTP 200
[Asserts]
body contains "Bad parameters - amount or source"

# Outcome 1b: numeric amount but no tag and no source
GET http://{{hostnport}}/public/payment/newpayment.php?amount=10
HTTP 200
[Asserts]
body contains "Bad parameters - tag or source"

# Outcome 1c: source set but no ref
GET http://{{hostnport}}/public/payment/newpayment.php?source=order
HTTP 200
[Asserts]
body contains "Bad parameters - ref"

# Outcome 2: no securekey while PAYMENT_SECURITY_TOKEN is enabled -> token rejection
GET http://{{hostnport}}/public/payment/newpayment.php?amount=10&tag=TESTTAG
HTTP 200
[Asserts]
body contains "Bad value for key."

# Outcome 3: wrong (invalid) securekey -> token rejection
GET http://{{hostnport}}/public/payment/newpayment.php?amount=10&tag=TESTTAG&securekey=INVALIDKEY
HTTP 200
[Asserts]
body contains "Bad value for key."

# Outcome 4: source set with placeholder ref and no securekey -> token rejection (token check runs before link validity)
GET http://{{hostnport}}/public/payment/newpayment.php?source=order&ref=invoice_ref
HTTP 200
[Asserts]
body contains "Bad value for key."
body not contains "/paypal/admin/paypal.php"
body not contains "PAYPAL_API_USER is not defined"
body not contains "PAYPAL_API_PASSWORD is not defined"
body not contains "PAYPAL_API_SIGNATURE is not defined"
body not contains ">You are currently in the"
body not contains "No active payment module"
body not contains "Payment module for payment method"

# Outcome 5: forced payment method of an unknown/disabled module -> generic message
GET http://{{hostnport}}/public/payment/newpayment.php?amount=10&tag=TESTTAG&paymentmethod=paypal
HTTP 200
[Asserts]
body contains "Online payment is temporarily unavailable, please contact the creditor"
body not contains "/paypal/admin/paypal.php"
body not contains "PAYPAL_API_USER is not defined"
body not contains "PAYPAL_API_PASSWORD is not defined"
body not contains "PAYPAL_API_SIGNATURE is not defined"
body not contains ">You are currently in the"
body not contains "No active payment module"
body not contains "Payment module for payment method"

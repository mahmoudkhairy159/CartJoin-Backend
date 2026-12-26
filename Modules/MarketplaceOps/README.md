# Marketplace policy and service commitments

[Publication requirements](App/Services/VendorPublicationRequirements.php) evaluate the applicable policy and evidence before publication. Private document contents stay outside the response. The [order commitment service](App/Services/OrderOperationsCommitmentService.php) uses the policy accepted before confirmation. Later acceptance cannot impose a retroactive dispatch deadline.

See [policy and receipt tests](Tests/Feature/OperationsWorkflowTest.php) and [permission tests](Tests/Feature/OperationsApiTest.php). Permission to view a case does not grant permission to decide it.

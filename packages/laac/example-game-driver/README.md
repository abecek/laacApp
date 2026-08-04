# LAAC Example Game Driver

This development-only package proves that an independently namespaced package can depend on the complete
`laac/account-maker` project, use its public game-driver contracts, and register itself through Laravel package
discovery. It intentionally returns empty datasets and contains no TFS or other engine-specific SQL.

Do not enable this package on a deployed installation. It is installed through `require-dev` and serves as executable
documentation plus a contract-test fixture for community driver authors.

# Content Infrastructure

`EloquentPublicPostReader` implements the public Content reader against the application database, including published
date/status filtering, pagination, slug lookup, and DTO mapping. Future CMS persistence, filesystem, and media adapters
belong here as the write side is introduced.

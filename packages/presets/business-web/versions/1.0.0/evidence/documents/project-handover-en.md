# TOR2Build Standard v1 Project Handover

**State:** APPROVED
**Language:** English
**ProjectSpec snapshot:** 50000000-0000-4000-8000-000000000001
**Snapshot hash:** `004c3d1d53ba208dc9150c7a046802ba716d6fc103da9ad045a1f829ace8b8d2`
**Template:** 1.0.0

# Project overview

## Purpose and scope

This representative business web application demonstrates the TOR2Build Standard v1 baseline. It provides a Laravel modular monolith, an Inertia Vue interface, PostgreSQL persistence, Redis-backed work, Khmer and English localization, and portable deployment assets.

Requirements: STD-1, STD-5

Source references:

- tor2build-standard@1.0.0
- artifact 004c3d1d53ba

# Architecture and modules

## System boundaries

HTTP controllers validate and authorize requests, then delegate business work to application actions. Web and API entry points share domain rules. The generated source contains backend, web, deployment, documentation, and API collection boundaries.

Requirements: STD-5

Source references:

- generation-manifest.json

# Data and integrity

## PostgreSQL model

PostgreSQL is authoritative. Migrations create users, sessions, cache, queues, Pulse metrics, authorization, audit records, provinces, and assets with foreign keys, indexes, and uniqueness constraints. Representative seed data is synthetic.

Requirements: STD-8

Source references:

- backend/database/migrations

# Security and access

## Authentication authorization audit and MFA

The web application uses database-backed Laravel sessions, CSRF protection, policies, role and permission checks, security event logging, and redaction of sensitive values. Privileged roles must enroll TOTP MFA, confirm a six-digit code, save one-time recovery codes, and complete a challenge on later logins.

Requirements: STD-6

Source references:

- backend/app/Http/Controllers/Web/MfaController.php

# Deployment and operations

## Local deployment

Docker Compose starts PostgreSQL, Redis, PHP-FPM, Nginx, Laravel Horizon, Laravel Pulse, and the scheduler. Horizon supervises bounded Redis workers and records queue metrics; Pulse stores operational metrics in PostgreSQL. Both dashboards require an authenticated active user with operations.view permission and privileged-role MFA.

Requirements: STD-14

Source references:

- compose.yaml
- backend/config/horizon.php
- backend/config/pulse.php
- docs/en/handover.md

# Verification results

## Executed checks

Locked dependency installation, zero-advisory Composer and npm checks, complete dependency and license inventory, PostgreSQL migration and seed, 11 backend tests with 80 assertions, formatting, static analysis, frontend type checks, frontend test, production build, Horizon and Pulse runtime checks, isolated startup, and independent source ZIP reinstall passed for this exact artifact revision.

Requirements: STD-15, STD-17

Source references:

- p10-evidence.json

# Handover and limitations

## Operator responsibilities

Replace all example secrets, keep production configuration outside source control, monitor Horizon failed jobs and Pulse signals, test backup restoration, and configure external alert destinations before production use. This document is verification evidence, not security certification or signed user acceptance.

Requirements: STD-16, STD-18

Source references:

- docs/en/handover.md

# Traceability appendix

Source versions: 60000000-0000-4000-8000-000000000001

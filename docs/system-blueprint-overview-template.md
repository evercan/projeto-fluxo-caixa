# System Blueprint — [Product / Context Name]

## Overview

In this section, please include a short but complete description about the application(s) that this document is related to.

Consider including:

- Purpose of the application(s)
- Main users or systems that interact with it
- High-level capabilities

---

## Responsibles

| Role                  | Email                |
| --------------------- | -------------------- |
| Engineering Manager   | _email@company.com_  |
| Group Product Manager | _email@company.com_  |

---

## Architecture Diagrams

Add links to diagrams that represent the current architecture (e.g. C4).

| Description                             | Link / path   |
| --------------------------------------- | ------------- |
| _e.g. System context or component view_ | _path or URL_ |

---

## Resources

List the main infrastructure resources used by this application.

### Databases

| Name / identifier   | Type       | Purpose                  | Env  |
| ------------------- | ---------- | ------------------------ | ---- |
| _example-db_        | PostgreSQL | Primary application data | prod |

Example for Azure:

| Name / identifier | Type   | Purpose   | Env    | Subscription   | RG    | Region           |
| ----------------- | ------ | --------- | ------ | ------------   | ----- | ---------------- |
| _example-cosmos_  | _type_ | _purpose_ | _env_  | _subscription_ | _rg_  | _example-region_ |

### Queues / Message brokers

| Name / identifier   | Type     | Purpose          | Env  |
| ------------------- | -------- | ---------------- | ---- |
| _example-queue_     | RabbitMQ | Order events     | prod |

### Caches

| Name / identifier   | Type  | Purpose        | Env  |
| ------------------- | ----- | -------------- | ---- |
| _example-cache_     | Redis | Session / data | prod |

### Serverless Functions

Example for Azure:

| Function App      | Function name   | Purpose   | Env  | Subscription   | RG    | Region           |
| ----------------- | --------------- | --------- | ---- | -------------- | ----- | ---------------- |
| _example-funcapp_ | _function-name_ | _purpose_ | _env_| _subscription_ | _rg_  | _example-region_ |
| _example-funcapp_ | _another-func_  | _purpose_ | _env_| _subscription_ | _rg_  | _example-region_ |

### Storage

| Name / identifier | Type   | Purpose   | Env  |
| ----------------- | ------ | --------- | ---- |
| _example-bucket_  | S3     | _purpose_ | prod |

Example for Azure:

| Name / identifier     | Type              | Purpose   | Env   | Subscription   | RG    | Region           |
| --------------------- | ----------------- | --------- | ----- | -------------- | ----- | ---------------- |
| _example-storageacct_ | Storage Account   | _purpose_ | _env_ | _subscription_ | _rg_  | _example-region_ |

### AI

Example for Azure AI Hub:

| Name / identifier          | Type                                      | Purpose   | Env   | Subscription   | RG    | Region           |
| -------------------------- | ----------------------------------------- | --------- | ----- | -------------- | ----- | ---------------- |
| _example-ai-hub_           | Deployed model (_model_)(_model-version_) | _purpose_ | _env_ | _subscription_ | _rg_  | _example-region_ |
| _example-ai-hub_           | Azure ML Prompt Flow (_deployment-name_)  | _purpose_ | _env_ | _subscription_ | _rg_  | _example-region_ |

### Serverless automated workflows

Example for Azure Logic App:

| Name / identifier   | Workflow name           | Purpose   | Env   | Subscription   | RG    | Region           |
| ------------------- | ----------------------- | --------- | ----- | -------------- | ----- | ---------------- |
| _example-logic-app_ | _workflow-name_         | _purpose_ | _env_ | _subscription_ | _rg_  | _example-region_ |
| _example-logic-app_ | _another-workflow-name_ | _purpose_ | _env_ | _subscription_ | _rg_  | _example-region_ |

### CDN / Edge

Example for Azure Front Door:

| Name / identifier   | Type            | Purpose   | Env   | Subscription   | RG    | Region           |
| ------------------- | --------------- | --------- | ----- | -------------- | ----- | ---------------- |
| _example-afd_       | Front Door      | _purpose_ | _env_ | _subscription_ | _rg_  | _example-region_ |

### Service Identity

Example for Azure Service Principal (SPN):

| Name / identifier | Application ID             | Tenant ID   | Purpose   | Env   |
| ----------------- | -------------------------- | ----------- | --------- | ----- |
| _example-app-spn_ | _xxxxxxxx-xxxx-xxxx-xxxx-_ | _tenant-id_ | _purpose_ | _env_ |

### Service Account

Example for email account:

| Email                     | Purpose   | Env   |
| ------------------------- | --------- | ----- |
| _integration@company.com_ | _purpose_ | _env_ |

### Push & In-App Messaging

Example for Firebase Cloud Messaging (FCM):

| Name / identifier  | Type                     | Purpose   | Env   | Project ID   |
| ------------------ | ------------------------ | --------- | ----- | ------------ |
| _example-firebase_ | Firebase Cloud Messaging | _purpose_ | _env_ | _project-id_ |

### App configuration

Example for Firebase Remote Config:

| Name / identifier  | Type                   | Purpose   | Env   | Project ID   |
| ------------------ | ---------------------- | --------- | ----- | ------------ |
| _example-firebase_ | Firebase Remote Config | _purpose_ | _env_ | _project-id_ |

### Other resources

Add other resources as needed.

---

## Monitoring

### APM

Example for New Relic:

| Name       | Account   | Env    | Link   |
| ---------- | --------- | ------ | ------ |
| _app-name_ | _account_ | _env_  | _link_ |

### Dashboards

Example for New Relic:

| Name       | Purpose   | Account   | Env    | Link   |
| ---------- | --------- | --------- | ------ | ------ |
| _app-name_ | _purpose_ | _account_ | _env_  | _link_ |

### Alerts

| Name              | Condition / severity  | Runbook / action  |
| ----------------- | --------------------- | ----------------- |
| _High error rate_ | Error rate > 5%       | [runbook link]    |

---

## Repositories

| Repository   | Type                              | Purpose   | Tech stack   |
| ------------ | --------------------------------- | --------- | ------------ |
| _git-url_    | _App \| Backend \| Microfrontend_ | _purpose_ | _tech-stack_ |

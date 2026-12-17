# Corporate Pre-Health Checkup Feature

## 1. Overview

Develop a **Corporate Pre-Health Checkup** feature under the Billing & Registration module. This feature will be similar to the existing Health Package functionality, with additional corporate company and employee management capabilities.

The Marketing Team will manage corporate companies, their employee records, and predefined exam configuration groups. Cash Executives will use these configurations to generate bills for eligible corporate employees.

The system should support two primary workflows:

- **Marketing Team:** Manage corporate companies, employees, and exam configuration groups.
- **Cash Executive:** Search for corporate employees and generate their pre-health checkup bills.

## 2. Corporate Management (Marketing Team)

The Marketing Team will be responsible for maintaining corporate company information and their associated employees.

### 2.1 Corporate Company Management

- Create, update, view, and manage corporate company records.
- Maintain relevant company information.
- Assign one or multiple exam configuration groups to a corporate company.

### 2.2 Exam Configuration Groups

A corporate company can have multiple exam configuration groups.

For example:

**Company: X Corporation**

- Group A
    - Test Item 1
    - Test Item 2
    - Test Item 3
- Group B
    - Test Item 4
    - Test Item 5
    - Test Item 6

Each group represents a predefined collection of examinations that can be assigned to eligible employees.

### 2.3 Employee Management

- Maintain an employee list under each corporate company.
- Store employee information, including name, employee ID, phone number, and other relevant patient information.
- Assign an appropriate exam configuration group to each employee.
- An employee must be associated with a specific corporate company and an assigned exam configuration group.

## 3. Corporate Pre-Health Checkup Billing (Cash Executive)

Introduce a new billing mode named **Corporate Pre-Health Checkup**.

Add a new switch button labeled **"Corp. Pre-health Entry"** in the third position of the existing billing mode switch buttons.

When activated, the system should display a modified billing form specifically designed for corporate pre-health checkups.

### 3.1 Patient Selection

The patient section will contain the following fields:

**1. Corporate Company**

- A searchable dropdown to select a corporate company.
- Once a company is selected, the employee search field should display employees belonging to that company only.

**2. Corporate Employee Search**

- A searchable employee dropdown.
- Employees should be searchable by name.
- Each dropdown result should display:
    - First line: Employee Name.
    - Second line: Employee ID and Phone Number.

Once an employee is selected, the system should automatically populate the corresponding patient information.

**Important restrictions:**
- All automatically populated patient information fields must be read-only.
- Cash Executives must not be able to modify any employee information.
- Only employees registered under the selected corporate company should be available for selection.

### 3.2 Referral Section

The referral section should follow the existing Health Package billing form behavior.

- Self should be selected by default.
- The Cash Executive can change the referral source when necessary.
- No Marketing Employee Reference field should be displayed.

### 3.3 Automatic Exam Selection

Once a corporate employee is selected:

- The system should automatically retrieve the exam configuration group assigned to that employee.
- All examination items belonging to that group should be populated in the billing form.
- The Cash Executive should not need to manually select individual examination items.

### 3.4 Billing Restrictions

Apply the following business rules:

1. **One-Time Checkup:** Each corporate employee can receive only one Corporate Pre-Health Checkup service.
2. **Duplicate Prevention:** The system must prevent generating another checkup bill for an employee who has already received the service.
3. **Due-Only Billing:** All Corporate Pre-Health Checkup bills must be generated as due.
4. **Payment Restrictions:** Hide the payment section and all payment-related options from this billing form. Cash Executives must not be able to collect payment during bill generation.

## 4. Health Package – Prescription Requirement Update

Modify the existing Health Package billing functionality.

Currently, capturing a prescription is treated as a requirement. Change this behavior as follows:

- Prescription capture must be optional for Health Package billing.
- Prescription capture must also be optional for Corporate Pre-Health Checkup billing.
- Cash Executives should be able to generate bills without uploading or capturing a prescription.

## 5. Summary of Business Rules

| Feature | Business Rule |
|---|---|
| Corporate Management | Managed by Marketing Team |
| Employee Management | Employees belong to a corporate company |
| Exam Configuration | Multiple groups per company |
| Employee Assignment | Each employee is assigned an exam configuration group |
| Employee Search | Search by employee name |
| Employee Information | Automatically populated and read-only |
| Exam Selection | Automatically populated based on assigned group |
| Referral | Self by default; editable |
| Marketing Reference | Not applicable |
| Checkup Eligibility | One checkup service per employee |
| Billing Status | Always Due |
| Payment Collection | Hidden and disabled |
| Prescription | Optional for both Health Package and Corporate Pre-Health Checkup |

## 6. Expected Outcome

The final implementation should provide a dedicated corporate pre-health checkup billing workflow that allows Cash Executives to quickly generate bills for registered corporate employees without manually selecting examinations or modifying employee information.

The implementation should follow the existing Health Package architecture and UI patterns wherever possible to maintain consistency across the Billing & Registration module.

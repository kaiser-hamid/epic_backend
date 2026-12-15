# Health Package Management & Billing

## 1. Overview

The Health Package feature will allow the Marketing team to create and manage predefined health packages consisting of multiple examinations at a fixed package price. Cash Executives will be able to generate invoices directly from these packages.

A Health Package is essentially a predefined group of examinations with a fixed selling price and a predetermined discount. Individual examination discounts and no-discount policies will not apply to health package billing.

### Example

Suppose the Marketing team creates a package containing the following examinations:

- Exam A
- Exam B
- Exam C
- Exam D
- Exam E

| Description | Amount |
|---|---:|
| Total examination price (without discount) | ৳5,000 |
| Fixed package price | ৳4,200 |
| Effective package discount | ৳800 |

The system will automatically calculate the discount based on the difference between the total examination price and the fixed package price.

The Marketing team only needs to select the examinations, provide a package name, and define its fixed selling price.

---

## 2. Health Package Configuration (Marketing Team)

The Marketing team will have a dedicated interface to create and manage health packages.

### Required Fields & Functionality

1. **Package Name:** A unique and descriptive name for the health package.
2. **Examinations:** Select multiple examinations to include in the package.
3. **Package Price:** Define a fixed selling price for the entire package.
4. **Total Examination Price:** Automatically calculated based on the selected examinations' regular prices.
5. **Package Discount:** Automatically calculated as the difference between the total examination price and the package price.
6. **Delivery Time:** Configure the expected delivery time, similar to the existing examination settings.
7. **Active Status:** Maintain an active/inactive status for each package.

### Automatic Needle & Vacuette Configuration

When saving a package, the backend will automatically identify the required needles and vacuettes for the selected examinations based on their existing configurations.

These requirements will be stored in the package configuration alongside the examination items.

This will eliminate the need to manually add examination rows or vacuettes during package billing.

---

## 3. Billing Interface – Invoice Entry Toggle

The existing **New Invoice Entry** interface will have an additional navigation button at the end of its heading area.

- **New Health Package Entry**

Clicking this button will navigate the user to a separate Health Package Entry page, with a corresponding URL change.

Both pages will have a toggle button to switch between the two entry forms:

- New Invoice Entry
- New Health Package Entry

### UI Requirements

- Both toggle buttons must have a fixed width.
- Their dimensions should remain consistent regardless of the text or currently active page.
- Switching between the forms should provide a consistent and stable user experience without layout shifting.

---

## 4. New Health Package Entry – Billing Form

The Health Package Entry form will be a simplified version of the existing New Invoice Entry form, retaining the necessary billing functionality.

### 4.1 Doctor Reference

- A default doctor reference will be configured in the backend configuration.
- The doctor reference will be automatically populated when opening the Health Package Entry form.
- Cash Executives will still be able to change the doctor reference manually if required.

### 4.2 Patient Information

Patient information will follow the existing invoice entry workflow.

All existing patient identification and information-related functionality should remain consistent with the general invoice entry form.

### 4.3 Health Package Selection

A searchable Health Package dropdown will be displayed above the examination list panel.

Once a package is selected:

- All examinations included in that package will automatically populate the examination list.
- The package's fixed price and calculated discount will be applied automatically.
- The examination fields will remain editable under all circumstances.
- No manual Add Row functionality will be required.
- No manual Add Vacuette functionality will be required.
- Required needles and vacuettes will be automatically populated based on the saved package configuration.

### 4.4 Examination List Columns

The examination list in Health Package Entry will have a simplified column structure.

The following columns will not be displayed:

- Discount (Amount)
- Discount (%)
- Delivery Status
- Delivery Time

Other necessary examination information will remain available.

---

## 5. Patient Type & Discount Handling

The Health Package billing workflow will use a dedicated internal patient type: **Health Package**.

However:

- This patient type will not be visible to users anywhere in the interface.
- It will be assigned automatically by the backend.
- No patient type selection will be required from the Cash Executive.
- No manual discount entry will be available.
- Individual examination discount rules and no-discount policies will be bypassed for this workflow.
- The package's predefined discount will be applied automatically.

The discount displayed in the billing calculation will represent the difference between the total regular examination price and the fixed package price.

---

## 6. Delivery Time Calculation

The delivery time configured during Health Package creation will be used to calculate the expected delivery time during billing.

- The system will automatically calculate the delivery time based on the selected package configuration.
- Cash Executives will be allowed to modify the calculated delivery time when necessary.

---

## 7. Payment & Billing Information

The following fields and functionalities will remain consistent with the existing general invoice entry workflow:

1. Payment Method
2. Payment Amount
3. Remarks
4. Total Amount Calculation
5. Invoice Saving and Generation

The amount calculation must follow the selected package's fixed selling price rather than applying individual examination discounts.

---

## 8. Marketing Staff Information

The Health Package billing process must also capture and maintain the Marketing Staff's name.

This information should be associated with the generated invoice so that the organization can identify which Marketing Staff member is responsible for the package sale.

---

## 9. Business Rules & Important Considerations

1. A Health Package consists of multiple predefined examinations.
2. Each package has one fixed selling price.
3. The package discount is calculated automatically.
4. Individual examination discount rules and no-discount policies must not affect package pricing.
5. Only active packages should be available for selection during billing.
6. The backend must assign the internal patient type as Health Package automatically.
7. The configured default doctor reference must be populated automatically but remain editable.
8. Examination items must be editable after package selection.
9. Needles and vacuettes must be populated automatically from the saved package configuration.
10. Delivery time must be calculated from the package configuration but remain editable.
11. The Marketing Staff's name must be recorded against the invoice.
12. Existing general invoice entry functionality must remain unaffected.

---

## 10. Expected Outcome

The Health Package feature will provide a streamlined workflow where:

- The Marketing team defines examination packages and their fixed prices.
- The Cash Executive selects a package instead of manually adding multiple examinations.
- The system automatically populates examination items, required needles, and vacuettes.
- Package pricing and discounts are calculated automatically.
- Patient registration, payment collection, and invoice generation follow the existing billing workflow.

The overall objective is to simplify package sales, eliminate repetitive data entry, ensure consistent package pricing, and maintain accurate billing records.

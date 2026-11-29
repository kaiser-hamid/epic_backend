In main branch, update the registration and billing module. It was minimal featured to run the blood bank module. Now we'll make this full fledged module.
Create brief.md file within shared module. The current features are as follows,

1. There are patient types that defines the discount availabilities. Currently, there are several patient types in current system such as "General Patient", "HN Card Patient", "Staff/Family/Relatives", "Corporate Patient", "Director & Shareholder/Family/Relatives", "Doctors", "Epic Sister Concern", "Epic Vendors & Service Provider".
   The discount policy are as follows,

a) General Patient => General discount 25% for all test (Pathology, Pathology Special, Imaging(without CT & MRI), CT & MRI. No extra input required.

b) HN Card Holder => We provide cards to special persons where all cards individually configured for discount. e.g.: Card A discount is different from Card B. It's about config data in our system. Note: If selected, a conditional "Card Number" input will be required.

c) Corporate Patient => We make contract with various companies where their employees (including their family) come to us, Shows their ID card, and we give them 30% discount for pathology(all), and 20% imaging(all). This is default settings, but some special company could have higher(different) discount. Amount cannot be DUE, employees pay these. Note: If selected, "Corporate ID" & "Patient ID" number input will be required.

Another policy for corporate is, we contract for some pre-join health packages (group of tests), corporate company sends us the list, we input that list in our system and inform in billing system. They come to billing, with the help of phone number, we identify them and click the package. Bill generated and proceed. Corporate company will pay this bill (or already paid). One employee can take this service if he is enlisted in the provided list (and can consume once).

d) Staff & Family => Three types of discount, Family(self, spouse, children, parents, parents-in-law), Closed relatives (cousin, uncle, aunt, sister, brother, brother-in-law, etc.), Known person 35 for pathology, 25 for imaging.

Note: All discount policies mentioned in the reference files. "E:\decus\epic_erp\backend\docs\discount" directory has the reference images regarding this.

2. There 5 types of Test primarily. Lab (Pathology), Non-Lab (Imaging), Blood Bank, Dental, and Outsourcing. Their departments are as follows,

Lab/Pathology =>
Biochemistry
Clinical Pathology
Haematology
Cyto-Pathology
Hormone
Microbiology
Molecular Biology
Serology
Outsourcing
Covid Lab
Covid Antigen Lab

Non-Lab(Imaging) =>
Radiology
MRI
Audiometry
OPG
X-Ray
Dental X-Ray
CBCT
USG
CT Scan
ECG
EEG
Echo

Note: All pathology test items will be billed group under the name pathology. For Non-Lab copy, they are group by department wise. e.g.: If a patient has 2 microbiology, 1 hormone, 2 X-Ray, 3 USG. So, one customer copy, one Lab copy (Heading => "Department: Pathology (Sample Collection)", 2 Non-Lab copies (Department: X-Ray (Room no.: 602) & Department: USG (Room no.: 801).

3. Bill amount adjustment after discount apply is now Ceiling to next 10th. It will be floor actually. e.g.: if the discounted price is 1963, it will be 1960 and we discount will be adjusted in respective test items automatically(increase actually, ask me about the rule later).

4. Delivery time will be stored while a test is configured. Default Invoice delivery time will be the minimum delivery time from the selected test items in the invoice. User can change this manually. If the Invoice default delivery time is shorter than any test items in the invoice, that test item will hold its individual delivery time just after its title.
   Whenever user change the invoice default delivery time and covers that time, That individual mentioned delivery time will gone.
   e.g.: 2 test items added. Test A dt at 4pm and Test B dt at 8pm. So, the invoice's default delivery time will be 4pm and In the list, Title for the test B will be "Test B (delivery time: 18/10/2026 8:00pm)". If user change the invoice's default time to 8pm or later, title will be changed to "Test B".

5. Delivery Status rules:
   Each item row will have another column "Delivery status" dropdown input. The default value will be "NORMAL". User can change it to "URGENT". Not test items like "Consumables" doesn't hold delivery status at all. 
   There are some special items that are not actual test item. "D001 Urgent delivery" is one of them. There are 3 urgent delivery items user can select in bill, and it will allow user to make test item's delivery status urgent based on the following rules,
   D001 => One test item can be set urgent delivery (50tk),
   D002 => Two (100tk),
   D010 => More than two (all to be precise)
   Note: only one delivery items can be selected. If user choose D001, he cannot make test items urgent more than one. If D002, then he must select two. Otherwise, show warning at the time of submitting the bill and stop proceeding.
   If D010, user must set 3 or more items urgent

6. "Vacuette and needle" items will be added on bill automatically if the bill items demand it.
   Note that,
   a) A bill needs only one needle (if any test needs it, but not more than one).
   b) Generally each test requires a container/vacuette/tube. Once container holds a unique LAB ID(barcode). Sometimes, a container will cover multiple tests. It depends on Lab department, Analyzer machine, and report process/sheet. I'll provide you proper data regarding this rule.
   c) Some tests are grouped. e.g.: In diabetes, patient gives blood, eat glucose, and gives blood again after 2 hours. In that case, 2 separate tube, 2 needles, but one single reports.
   In this case, 2 needle will be billed and test will be grouped.
   Note: For now, make each exam with one dedicated vacuette and a needle for a whole bill. 

8. There will be 2 payment methods, "Cash" and "Online Payment". In older system, they just store the transaction number in remarks input. Rename the current save button conditionally (default is "Save & Print"). "Save & Print" if the payment method is Cash, "Save & Generate Invoice" if the payment is Online Payment. "Save & Generate Invoice" button will just save the bill, generates Invoice no, and shows in frontend (top of the invoice form, and whole form will be readonly). Patient can later pay using that invoice number, payment status will be updated under the hood. "Save & Generate Invoice" will turn into "Print Invoice" button along with A "Refresh" button next to it (if the form has a valid generated invoice no). Patient confirms that payment done, user clicks on Refresh button, see that payment already paid, and hit "Print Invoice" button. In this case, Noting to save, just print that invoice if amount paid properly. Otherwise, show a msg. Only cash payment method supports the DUE bill print.

9. Staff/Employee Ref info is now stored properly. Purpose: It will act like marketing reference or tracing employees that refer how much patient to the company. 
10. There are another Staff/Employee field that relies on Patient type, and it defines the discount policy. Purpose: it is stored for the report to know how much discount referral an employee consumes.

11. Exam/Test setup: "E:\decus\epic_erp\backend\docs\exam-setup" this directory has older system reference screenshot and a README.md file regarding exam setup. For now, I just need exam setup for billing purpose. I'll cover the full exam setup once I start working on Pathology module.

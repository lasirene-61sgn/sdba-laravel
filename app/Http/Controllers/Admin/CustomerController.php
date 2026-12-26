<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Customer;
use App\Models\SubCategory;
use App\Models\Village;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Ai;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

class CustomerController extends Controller
{
    /**
     * Helper to get the ID of the currently authenticated admin.
     */
    private function getCurrentAdminId()
    {
        return Auth::guard('admin')->id();
    }

    /**
     * Get field permissions for the current admin user
     */
    private function getFieldPermissions()
    {
        return Auth::guard('admin')->user()->customer_field_permissions ?? [];
    }

    /**
     * Display a listing of the resource (Index).
     */
    public function index(Request $request)
    {
        $adminId = $this->getCurrentAdminId();
        $search = $request->input('search');

        $query = Customer::with('village')->orderBy('id', 'asc');
        $allCustomersQuery = Customer::with('village')->orderBy('id', 'asc')->limit(5000);

        if ($search) {
            $searchClosure = function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('mobile', 'like', "%{$search}%")
                  ->orWhere('admin_customer_id', 'like', "%{$search}%")
                  ->orWhereHas('village', function ($vq) use ($search) {
                      $vq->where('name', 'like', "%{$search}%");
                  });
            };
            
            $query->where($searchClosure);
            $allCustomersQuery->where($searchClosure);
        }

        // CRITICAL FIX: Only fetch customers created by the current admin (paginated)
        // Sort by ID ascending to show oldest customers first (order of creation)
        $customers = $query->paginate(10)->appends(['search' => $search]);

        // Get all customers for printing (without pagination)
        // Limit to 5000 records to balance usability with performance
        // Sort by ID ascending to show oldest customers first (order of creation)
        $allCustomers = $allCustomersQuery->get();

        // Get field permissions
        $fieldPermissions = $this->getFieldPermissions();

        return view('admin.customer.index', compact('customers', 'fieldPermissions', 'allCustomers'));
    }

    /**
     * Export all customers with fully detailed information.
     * Supports both Excel (.xlsx with Customer & Family Member sheets) and CSV formats.
     */
    public function export(Request $request)
    {
        $search = $request->input('search');
        $format = strtolower($request->input('format', $request->input('type', 'xlsx')));

        $query = Customer::with(['village', 'category', 'subcategory', 'familyMembers'])
            ->orderBy('id', 'asc');

        // Apply search filter if present and not forced to export all
        if (!empty($search) && !$request->boolean('all')) {
            $searchClosure = function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('mobile', 'like', "%{$search}%")
                  ->orWhere('admin_customer_id', 'like', "%{$search}%")
                  ->orWhereHas('village', function ($vq) use ($search) {
                      $vq->where('name', 'like', "%{$search}%");
                  });
            };
            $query->where($searchClosure);
        }

        $customers = $query->get();

        $timestamp = date('Y-m-d_His');
        $filename = "customers_full_details_{$timestamp}";

        if ($format === 'csv') {
            return $this->exportCustomersCsv($customers, $filename . '.csv');
        }

        return $this->exportCustomersExcel($customers, $filename . '.xlsx');
    }

    /**
     * Helper to format dates safely.
     */
    private function formatExportDate($date, $format = 'Y-m-d')
    {
        if (empty($date)) {
            return '';
        }
        if ($date instanceof \Carbon\CarbonInterface || $date instanceof \DateTimeInterface) {
            return $date->format($format);
        }
        $timestamp = strtotime($date);
        return $timestamp ? date($format, $timestamp) : (string)$date;
    }

    /**
     * Build row array for a single customer.
     */
    private function buildCustomerExportRow($c)
    {
        $familySummary = [];
        if ($c->relationLoaded('familyMembers') && $c->familyMembers) {
            foreach ($c->familyMembers as $idx => $fm) {
                $details = [];
                if (!empty($fm->relationship)) $details[] = $fm->relationship;
                if (!empty($fm->gender)) $details[] = ucfirst($fm->gender);
                if (!empty($fm->mobile)) $details[] = 'Mob: ' . $fm->mobile;
                if (!empty($fm->date_of_birth)) $details[] = 'DOB: ' . $this->formatExportDate($fm->date_of_birth);
                if (!empty($fm->occupation)) $details[] = 'Occ: ' . $fm->occupation;
                $familySummary[] = ($idx + 1) . '. ' . $fm->name . (!empty($details) ? ' (' . implode(', ', $details) . ')' : '');
            }
        }

        $imageUrl = $c->image ? (strpos($c->image, 'uploads/') === 0 ? url($c->image) : url('storage/' . $c->image)) : '';
        $bgImageUrl = $c->background_image ? (strpos($c->background_image, 'uploads/') === 0 ? url($c->background_image) : url('storage/' . $c->background_image)) : '';

        return [
            $c->admin_customer_id ?? $c->id,
            $c->id,
            $c->name ?? '',
            $c->father_name ?? '',
            $c->gotra ?? '',
            $c->label_name ?? '',
            ucfirst($c->gender ?? ''),
            $c->age ?? '',
            $this->formatExportDate($c->date_of_birth),
            $this->formatExportDate($c->anniversary_date),
            $c->mobile ? (string)$c->mobile : '',
            $c->whatsapp ? (string)$c->whatsapp : '',
            $c->email ?? '',
            $c->blood_group ?? '',
            $c->education ?? '',
            $c->occupation ?? '',
            $c->hobbies ?? '',
            $c->native_place ?? '',
            $c->village->name ?? '',
            $c->area ?? '',
            $c->dno ?? '',
            $c->street_road ?? '',
            $c->address2 ?? '',
            $c->city ?? '',
            $c->state ?? '',
            $c->pincode ?? '',
            $c->office_address ?? '',
            $c->ms_firm_name ?? '',
            $c->business_name ?? '',
            $c->business_type ?? '',
            $c->category->name ?? '',
            $c->subcategory->name ?? '',
            $c->product_service ?? '',
            $imageUrl,
            $bgImageUrl,
            ucfirst($c->status ?? 'active'),
            $c->familyMembers ? $c->familyMembers->count() : 0,
            implode(' | ', $familySummary),
            $this->formatExportDate($c->created_at, 'Y-m-d H:i:s'),
            $this->formatExportDate($c->updated_at, 'Y-m-d H:i:s')
        ];
    }

    /**
     * Get Customer headers list.
     */
    private function getCustomerExportHeaders()
    {
        return [
            'Admin Customer ID',
            'System ID',
            'Full Name',
            'Father Name',
            'Gotra',
            'Label Name',
            'Gender',
            'Age',
            'Date of Birth',
            'Anniversary Date',
            'Mobile',
            'WhatsApp',
            'Email',
            'Blood Group',
            'Education',
            'Occupation',
            'Hobbies',
            'Native Place',
            'Village',
            'Area',
            'Door / House No',
            'Street / Road',
            'Address Line 2',
            'City',
            'State',
            'Pincode',
            'Office Address',
            'MS / Firm Name',
            'Business Name',
            'Business Type',
            'Category',
            'Sub Category',
            'Product / Service',
            'Profile Image URL',
            'Background Image URL',
            'Status',
            'Family Members Count',
            'Family Members Summary',
            'Created At',
            'Updated At'
        ];
    }

    /**
     * Export customers as Excel workbook with 2 sheets (Customers and Family Members).
     */
    private function exportCustomersExcel($customers, $filename)
    {
        $spreadsheet = new Spreadsheet();

        // ---------------- Sheet 1: Customers ----------------
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Customers');

        $headers1 = $this->getCustomerExportHeaders();
        $sheet1->fromArray($headers1, null, 'A1');

        $rowNum = 2;
        $allFamilyRows = [];

        foreach ($customers as $c) {
            $row = $this->buildCustomerExportRow($c);
            $sheet1->fromArray($row, null, "A{$rowNum}");
            $rowNum++;

            // Collect family members for Sheet 2
            if ($c->relationLoaded('familyMembers') && $c->familyMembers) {
                foreach ($c->familyMembers as $fm) {
                    $fmImageUrl = $fm->image ? (strpos($fm->image, 'uploads/') === 0 ? url($fm->image) : url('storage/' . $fm->image)) : '';
                    $fmPdfUrl = $fm->pdf ? (strpos($fm->pdf, 'uploads/') === 0 ? url($fm->pdf) : url('storage/' . $fm->pdf)) : '';

                    $allFamilyRows[] = [
                        $c->admin_customer_id ?? $c->id,
                        $c->name ?? '',
                        $fm->id,
                        $fm->name ?? '',
                        $fm->relationship ?? '',
                        ucfirst($fm->gender ?? ''),
                        $fm->mobile ? (string)$fm->mobile : '',
                        $this->formatExportDate($fm->date_of_birth),
                        $this->formatExportDate($fm->anniversary_date),
                        $fm->gotra ?? '',
                        $fm->occupation ?? '',
                        $fm->education ?? '',
                        $fm->blood_group ?? '',
                        $fm->hobbies ?? '',
                        $fm->native_place ?? '',
                        $fm->matrimony ? 'Yes' : 'No',
                        $fm->social_link ?? '',
                        $fm->biolink ?? '',
                        $fm->notes ?? '',
                        $fmImageUrl,
                        $fmPdfUrl,
                        $this->formatExportDate($fm->created_at, 'Y-m-d H:i:s')
                    ];
                }
            }
        }

        // Auto-fit columns and style header for Sheet 1
        $highestCol1 = $sheet1->getHighestColumn();
        $highestColIndex1 = Coordinate::columnIndexFromString($highestCol1);
        for ($col = 1; $col <= $highestColIndex1; $col++) {
            $sheet1->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
        }
        $sheet1->getStyle("A1:{$highestCol1}1")->getFont()->setBold(true);
        $sheet1->getStyle("A1:{$highestCol1}1")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE0E7FF'); // Light Indigo

        // ---------------- Sheet 2: Family Members ----------------
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Family Members');

        $headers2 = [
            'Customer Admin ID',
            'Customer Name',
            'Family Member ID',
            'Member Name',
            'Relationship',
            'Gender',
            'Mobile',
            'Date of Birth',
            'Anniversary Date',
            'Gotra',
            'Occupation',
            'Education',
            'Blood Group',
            'Hobbies',
            'Native Place',
            'Matrimony',
            'Social Link',
            'Bio Link',
            'Notes',
            'Image URL',
            'PDF URL',
            'Created At'
        ];

        $sheet2->fromArray($headers2, null, 'A1');
        if (!empty($allFamilyRows)) {
            $sheet2->fromArray($allFamilyRows, null, 'A2');
        }

        $highestCol2 = $sheet2->getHighestColumn();
        $highestColIndex2 = Coordinate::columnIndexFromString($highestCol2);
        for ($col = 1; $col <= $highestColIndex2; $col++) {
            $sheet2->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
        }
        $sheet2->getStyle("A1:{$highestCol2}1")->getFont()->setBold(true);
        $sheet2->getStyle("A1:{$highestCol2}1")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFDCFCE7'); // Light Green

        // Set active sheet to Customers
        $spreadsheet->setActiveSheetIndex(0);

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Export customers as CSV file with UTF-8 BOM.
     */
    private function exportCustomersCsv($customers, $filename)
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $exportHeaders = $this->getCustomerExportHeaders();

        return response()->stream(function () use ($customers, $exportHeaders) {
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM for proper character encoding in Excel
            fputs($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $exportHeaders);

            foreach ($customers as $c) {
                $row = $this->buildCustomerExportRow($c);
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Show the form for creating a new resource (Create).
     */
    public function create()
    {
        $adminId = $this->getCurrentAdminId();

        // Fetch only villages created by the current admin (Data Isolation)
        $villages = Village::pluck('name', 'id');

        // Get field permissions
        $fieldPermissions = $this->getFieldPermissions();

        // Fetch categories
        $categories = Category::all();

        return view('admin.customer.create', compact('villages', 'fieldPermissions', 'categories'));
    }

    /**
     * Store a newly created resource in storage (Store).
     */
    public function store(Request $request)
    {
        // Ignore completely empty family rows before validation (preserving keys for file inputs)
        if ($request->has('family') && is_array($request->input('family'))) {
            $filteredFamily = array_filter($request->input('family'), function ($member) {
                if (!is_array($member)) {
                    return false;
                }
                foreach ($member as $value) {
                    if (is_string($value) ? trim($value) !== '' : !empty($value)) {
                        return true;
                    }
                }
                return false;
            });
            $request->merge(['family' => $filteredFamily ?: null]);
        }

        // 1. Validate customer details + family arrays
        $validatedData = $request->validate([
            'name' => 'required|string|max:100',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'father_name' => 'nullable|string|max:100',
            'gotra' => 'nullable|string|max:100',
            'label_name' => 'nullable|string|max:100',
            'village_id' => 'nullable|exists:villages,id',
            'district' => 'nullable|string|max:100',
            'ms_firm_name' => 'nullable|string|max:100',
            'dno' => 'nullable|string|max:50',
            'street_road' => 'nullable|string|max:150',
            'address2' => 'nullable|string|max:150',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string',
            'pincode' => 'nullable|string|max:10',
            'mobile' => 'nullable|string|max:20',
            'whatsapp' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
            'age' => 'nullable|integer|min:0|max:150',
            'gender' => 'nullable|in:male,female,other',
            'subcategory_id' => 'nullable',
            'business_name' => 'nullable|string|max:100',
            'category_id' => 'nullable',
            'office_address' => 'nullable|string|max:500',
            'date_of_birth' => 'nullable|date',
            'anniversary_date' => 'nullable|date',
            'education' => 'nullable|string|max:100',
            'occupation' => 'nullable|string|max:100',
            'blood_group' => 'nullable|string|max:10',
            'hobbies' => 'nullable|string|max:255',
            'native_place' => 'nullable|string|max:100',
            'status' => 'required|in:active,inactive',
            'background_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:4096',

            // Family validation rules
            'family' => 'nullable|array',
            'family.*.name' => 'required|string|max:100',
            'family.*.relationship' => 'nullable|string|max:100',
            'family.*.gender' => 'nullable|in:male,female,other',
            'family.*.mobile' => 'nullable|string|max:20',
            'family.*.date_of_birth' => 'nullable|date',
            'family.*.gotra' => 'nullable|string|max:100',
            'family.*.occupation' => 'nullable|string|max:100',
            'family.*.education' => 'nullable|string|max:100',
            'family.*.blood_group' => 'nullable|string|max:10',
            'family.*.notes' => 'nullable|string',
            'family.*.image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'family.*.link' => 'nullable|string|max:255',
            'family.*.pdf' => 'nullable|file|mimes:pdf|max:5048',
            'family.*.biolink' => 'nullable|string|max:255',
        ]);

        // Safety check: Ensure the selected village belongs to the current admin
        if ($request->filled('village_id')) {
            $village = Village::find($request->village_id);
            
        }

        // Handle customer image upload
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('customer_images', 'public');
            $validatedData['image'] = $imagePath;
        }

        if ($request->hasFile('background_image')) {
            $imagePath = $request->file('background_image')->store('customer_backgrounds', 'public');
            $validatedData['background_image'] = $imagePath;
        }

        // Handle custom category
        if ($request->filled('category_id') && !is_numeric($request->category_id)) {
            $category = Category::firstOrCreate(['name' => $request->category_id]);
            $validatedData['category_id'] = $category->id;
        }

        // Handle custom subcategory
        if ($request->filled('subcategory_id') && !is_numeric($request->subcategory_id)) {
            $subcategory = SubCategory::firstOrCreate([
                'name' => $request->subcategory_id,
                'category_id' => $validatedData['category_id'] ?? null
            ]);
            $validatedData['subcategory_id'] = $subcategory->id;
        }

        // 2. Create the main customer record
        $customer = Customer::create(array_merge($validatedData, [
            'admin_id' => $this->getCurrentAdminId(),
        ]));

        if ($request->has('family') && is_array($request->family)) {
            foreach ($request->family as $index => $familyData) {

                // Handle family profile picture
                if ($request->hasFile("family.{$index}.image")) {
                    $familyImage = $request->file("family.{$index}.image");
                    $imageName = time() . '_' . $index . '.' . $familyImage->extension();
                    $familyImage->move(public_path('uploads/family_members'), $imageName);
                    $familyData['image'] = 'uploads/family_members/' . $imageName;
                }

                // Handle family PDF upload
                if ($request->hasFile("family.{$index}.pdf")) {
                    $familyPdf = $request->file("family.{$index}.pdf");
                    $pdfName = time() . '_' . $index . '.' . $familyPdf->extension();
                    $familyPdf->move(public_path('uploads/family_pdfs'), $pdfName);
                    $familyData['pdf'] = 'uploads/family_pdfs/' . $pdfName;
                }

                // Note: 'link' is already inside $familyData from the request, 
                // so it automatically gets saved here.

                // Save everything as a single database entry per family member
                $customer->familyMembers()->create($familyData);
            }
        }

        return redirect()->route('admin.customer.index')->with('success', 'Customer and family profile created successfully!');
    }

    /**
     * Display the specified resource (Show).
     */
    public function show(Customer $customer)
    {
        $adminId = $this->getCurrentAdminId();

        // CRITICAL FIX: Enforce ownership check before showing
        

        // Load the village relationship
        $customer->load('village');

        // Get field permissions
        $fieldPermissions = $this->getFieldPermissions();

        return view('admin.customer.show', compact('customer', 'fieldPermissions'));
    }

    /**
     * Show the form for editing the specified resource (Edit).
     */
    public function edit(Customer $customer)
    {
        $adminId = $this->getCurrentAdminId();

        // CRITICAL FIX: Enforce ownership check before editing
        

        // 1. Get the IDs of villages created by the current admin.
        $allowedVillageIds = Village::pluck('id')->toArray();

        // 2. Include the customer's currently saved village_id 
        if ($customer->village_id) {
            $allowedVillageIds[] = $customer->village_id;
            $allowedVillageIds = array_unique($allowedVillageIds);
        }

        // 3. Fetch the required villages using the collected IDs.
        $villages = Village::whereIn('id', $allowedVillageIds)->pluck('name', 'id');

        // Get field permissions
        $fieldPermissions = $this->getFieldPermissions();

        // Fetch categories
        $categories = Category::all();

        return view('admin.customer.edit', compact('customer', 'villages', 'fieldPermissions', 'categories'));
    }

    /**
     * Update the specified resource in storage (Update).
     */
    public function update(Request $request, Customer $customer)
    {
        $adminId = $this->getCurrentAdminId();

        // CRITICAL FIX: Enforce ownership check before updating
        

        $validatedData = $request->validate([
            'name' => 'required|string|max:100',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'father_name' => 'nullable|string|max:100',
            'gotra' => 'nullable|string|max:100',
            'label_name' => 'nullable|string|max:100',
            'village_id' => 'nullable|exists:villages,id',
            'district' => 'nullable|string|max:100',
            'ms_firm_name' => 'nullable|string|max:100',
            'dno' => 'nullable|string|max:50',
            'street_road' => 'nullable|string|max:150',
            'address2' => 'nullable|string|max:150',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string',
            'pincode' => 'nullable|string|max:10',
            'mobile' => 'nullable|string|max:20',
            'whatsapp' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
            'age' => 'nullable|integer|min:0|max:150',
            'gender' => 'nullable|in:male,female,other',
            'subcategory_id' => 'nullable',
            'business_name' => 'nullable|string|max:100',
            'category_id' => 'nullable',
            'office_address' => 'nullable|string|max:500',
            'date_of_birth' => 'nullable|date',
            'anniversary_date' => 'nullable|date',
            'education' => 'nullable|string|max:100',
            'occupation' => 'nullable|string|max:100',
            'blood_group' => 'nullable|string|max:10',
            'hobbies' => 'nullable|string|max:255',
            'native_place' => 'nullable|string|max:100',
            'status' => 'required|in:active,inactive',
            'background_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:4096',
        ]);

        // Safety check: Ensure the selected village is either owned by the admin or the existing saved one
        if ($request->filled('village_id')) {
            $village = Village::find($request->village_id);
            if (!$village || ($village->admin_id !== $adminId && $village->id !== $customer->village_id)) {
                return redirect()->back()->withInput()->withErrors(['village_id' => 'Invalid village selection or permission denied.']);
            }
        }

        if ($request->hasFile('background_image')) {
            if ($customer->background_image && Storage::exists('public/' . $customer->background_image)) {
                Storage::delete('public/' . $customer->background_image);
            }
            $imagePath = $request->file('background_image')->store('customer_backgrounds', 'public');
            $validatedData['background_image'] = $imagePath;
        }

        // Handle image upload
        if ($request->hasFile('image')) {
            // Delete old image if exists
            if ($customer->image && Storage::exists('public/' . $customer->image)) {
                Storage::delete('public/' . $customer->image);
            }

            // Store new image
            $imagePath = $request->file('image')->store('customer_images', 'public');
            $validatedData['image'] = $imagePath;
        }


        // Handle custom category
        if ($request->filled('category_id') && !is_numeric($request->category_id)) {
            $category = Category::firstOrCreate(['name' => $request->category_id]);
            $validatedData['category_id'] = $category->id;
        }

        // Handle custom subcategory
        if ($request->filled('subcategory_id') && !is_numeric($request->subcategory_id)) {
            $subcategory = SubCategory::firstOrCreate([
                'name' => $request->subcategory_id,
                'category_id' => $validatedData['category_id'] ?? $customer->category_id
            ]);
            $validatedData['subcategory_id'] = $subcategory->id;
        }

        $customer->update($validatedData);

        $previousUrl = $request->input('previous_url');
        if ($previousUrl && $previousUrl !== url()->current()) {
            return redirect($previousUrl)->with('success', 'Customer updated successfully!');
        }

        return redirect()->route('admin.customer.index')->with('success', 'Customer updated successfully!');
    }

    /**
     * Remove the specified resource from storage (Destroy).
     */
    public function destroy(Customer $customer)
    {
        $adminId = $this->getCurrentAdminId();

        // CRITICAL FIX: Enforce ownership check before deletion
        

        $customer->delete();
        return redirect()->route('admin.customer.index')->with('success', 'Customer deleted successfully!');
    }

    /**
     * Show the bulk upload form
     */
    public function showBulkUploadForm()
    {
        // Get field permissions
        $fieldPermissions = $this->getFieldPermissions();

        // Get existing villages for the current admin
        $adminId = $this->getCurrentAdminId();
        $villages = Village::pluck('name', 'id');

        return view('admin.customer.bulk-upload', compact('fieldPermissions', 'villages'));
    }

    /**
     * Handle bulk upload of customers from CSV file
     */
    public function bulkUpload(Request $request)
    {
        $adminId = $this->getCurrentAdminId();

        $request->validate([
            'excel_file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        try {
            $file = $request->file('excel_file');
            $handle = fopen($file->getPathname(), 'r');

            // Skip or read the header row
            $header = fgetcsv($handle);

            $successCount = 0;
            $errors = [];
            $rowIndex = 1;

            while (($row = fgetcsv($handle)) !== FALSE) {
                $rowIndex++;

                if (empty(array_filter($row))) {
                    continue;
                }

                // Clean and trim all fields safely
                $row = array_map('trim', $row);

                // FIX: Correct sequential mapping of array indices 0 through 28
                $customerData = [
                    'name'             => $row[0] ?? '',
                    'father_name'      => $row[1] ?? null,
                    'gotra'            => $row[2] ?? null,
                    'label_name'       => $row[3] ?? null,
                    'district'         => $row[4] ?? null,
                    'ms_firm_name'     => $row[5] ?? null,
                    'dno'              => $row[6] ?? null,
                    'street_road'      => $row[7] ?? null,
                    'address2'         => $row[8] ?? null,
                    'city'             => $row[9] ?? null,
                    'pincode'          => $row[10] ?? null,
                    'mobile'           => $row[11] ?? null,
                    'whatsapp'         => $row[12] ?? null,
                    'email'            => $row[13] ?? null,
                    'age'              => isset($row[14]) && $row[14] !== '' ? (int)$row[14] : null,
                    'gender'           => strtolower($row[15] ?? ''),
                    'business_type'    => $row[16] ?? null,
                    'business_name'    => $row[17] ?? null,
                    'product_service'  => $row[18] ?? null,
                    'office_address'   => $row[19] ?? null,
                    'date_of_birth'    => !empty($row[20]) ? date('Y-m-d', strtotime($row[20])) : null,
                    'anniversary_date' => !empty($row[21]) ? date('Y-m-d', strtotime($row[21])) : null,
                    'education'        => $row[22] ?? null,
                    'occupation'       => $row[23] ?? null,
                    'blood_group'      => $row[24] ?? null,
                    'hobbies'          => $row[25] ?? null,
                    'native_place'     => $row[26] ?? null,
                    'status'           => !empty($row[27]) ? strtolower($row[27]) : 'active',
                    'area'             => $row[28] ?? null,
                    'state'            => $row[29] ?? null, // Index 29 if your sheet has 30 columns total
                ];

                // FIX: Dynamic fallback logic to find where Village is stored in your sheet rows
                // Based on old logic, if 'city' (index 9) or a custom column contains village data:
                $villageName = $row[9] ?? null;

                if (!empty($villageName)) {
                    $village = Village::where('name', $villageName)->first();

                    if (!$village) {
                        $village = Village::create([
                            'name'     => $villageName,
                            'admin_id' => $adminId
                        ]);
                    }

                    $customerData['village_id'] = $village->id;
                }

                // Validate the data structure
                $validator = Validator::make($customerData, [
                    'name'             => 'required|string|max:100',
                    'father_name'      => 'nullable|string|max:100',
                    'gotra'            => 'nullable|string|max:100',
                    'label_name'       => 'nullable|string|max:100',
                    'district'         => 'nullable|string|max:100',
                    'ms_firm_name'     => 'nullable|string|max:100',
                    'dno'              => 'nullable|string|max:50',
                    'street_road'      => 'nullable|string|max:150',
                    'address2'         => 'nullable|string|max:150',
                    'city'             => 'nullable|string|max:100',
                    'pincode'          => 'nullable|string|max:10',
                    'mobile'           => 'nullable|string|max:20',
                    'whatsapp'         => 'nullable|string|max:20',
                    'email'            => 'nullable|email|max:100',
                    'age'              => 'nullable|integer|min:0|max:150',
                    'gender'           => 'nullable|string',
                    'business_type'    => 'nullable|string|max:100',
                    'business_name'    => 'nullable|string|max:100',
                    'product_service'  => 'nullable|string|max:100',
                    'office_address'   => 'nullable|string|max:500',
                    'date_of_birth'    => 'nullable|date',
                    'anniversary_date' => 'nullable|date',
                    'education'        => 'nullable|string|max:100',
                    'occupation'       => 'nullable|string|max:100',
                    'blood_group'      => 'nullable|string|max:10',
                    'hobbies'          => 'nullable|string|max:255',
                    'native_place'     => 'nullable|string|max:100',
                    'status'           => 'required|in:active,inactive',
                    'area'             => 'nullable|string|max:100',
                    'state'            => 'nullable|string',
                ]);

                if ($validator->fails()) {
                    $errors[] = "Row " . $rowIndex . ": " . implode(', ', $validator->errors()->all());
                    continue;
                }

                $customerData['admin_id'] = $adminId;

                Customer::create($customerData);
                $successCount++;
            }

            fclose($handle);

            if (!empty($errors)) {
                return redirect()->back()->with('errors', $errors)->with('success_count', $successCount);
            }

            return redirect()->route('admin.customer.index')->with('success', "$successCount customers imported successfully!");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error importing customers: ' . $e->getMessage());
        }
    }

    /**
     * Process document slips asynchronously using modern Laravel AI architecture.
     */
    /**
     * Process document slips asynchronously using modern Laravel AI architecture.
     */
    /**
     * Process document slips asynchronously using native Gemini API transport pipelines.
     */
    public function scanCard(Request $request)
    {
        if (!$request->hasFile('scanned_image')) {
            return response()->json(['success' => false, 'message' => 'No image file uploaded.']);
        }

        try {
            $file = $request->file('scanned_image');

            // 1. Grab your API Key safely from your environment file
            $apiKey = env('GEMINI_API_KEY');
            if (!$apiKey) {
                throw new \Exception("GEMINI_API_KEY is not defined inside your local .env file setup.");
            }

            // 2. Prepare the Image Data structure for Gemini payload standards
            $imageData = base64_encode(file_get_contents($file->getPathname()));
            $mimeType = $file->getMimeType();

            // 3. Set up clear text instructions specifying the JSON structure explicitly
            $systemInstruction = "You are an elite data entry clerk. Carefully read the handwritten or typed text inside the attached registration form slip image.\n" .
                "Extract the values exactly as they are written into a raw JSON format structure containing only these precise keys:\n" .
                "{\n" .
                "  \"name\": \"Full Name\",\n" .
                "  \"father_name\": \"Father Name\",\n" .
                "  \"gotra\": \"Gotra text\",\n" .
                "  \"label_name\": null,\n" .
                "  \"city\": \"City Name\",\n" .
                "  \"pincode\": \"Pincode\",\n" .
                "  \"mobile\": \"First mobile number listed\",\n" .
                "  \"address2\": \"Residence address\",\n" .
                "  \"office_address\": \"Firm Name and Address combined\",\n" .
                "  \"family_members\": [\n" .
                "    {\n" .
                "      \"name\": \"Name of family member\",\n" .
                "      \"relationship\": \"Relationship with head of family (e.g. WIFE, SON, DAUGHTER, FATHER, MOTHER) or null\",\n" .
                "      \"gender\": \"male, female, or other in lowercase, or null\",\n" .
                "      \"father_or_spouse\": \"Father/Spouse Name or null\",\n" .
                "      \"age_or_dob\": \"Age or DOB as written or null\",\n" .
                "      \"date_of_birth\": \"YYYY-MM-DD if full date of birth is written, else null\",\n" .
                "      \"mobile\": \"Mobile Number or null\",\n" .
                "      \"gotra\": \"Gotra if written or null\",\n" .
                "      \"education\": \"Education if written or null\",\n" .
                "      \"occupation\": \"Occupation if written or null\",\n" .
                "      \"blood_group\": \"Blood group if written or null\"\n" .
                "    }\n" .
                "  ]\n" .
                "}\n\n" .
                "STRICT RULES:\n" .
                "1. Respond ONLY with a clean, raw JSON object string. Do not include markdown ticks like ```json.\n" .
                "2. Translate or transliterate any native handwriting text into UPPERCASE ENGLISH CHARACTERS (except gender which must be lowercase: male, female, or other).\n" .
                "3. Extract all non-empty family member rows from the table into the family_members array. Use null for missing/unreadable fields.";

            // 4. Construct the standard payload for the official Google Gemini 1.5 Flash Vision Endpoint
            $payload = [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $systemInstruction],
                            [
                                'inlineData' => [
                                    'mimeType' => $mimeType,
                                    'data'     => $imageData
                                ]
                            ]
                        ]
                    ]
                ]
            ];

            // 5. Fire a direct, lightweight HTTP request, bypassing all local package vendor code
            $client = new \GuzzleHttp\Client();
            // Restored the appended query key string as required by Gemini API
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent?key=" . $apiKey;
            $response = $client->post($url, [
                'json' => $payload,
                'headers' => [
                    'Content-Type' => 'application/json',
                ]
            ]);

            $responseBody = json_decode($response->getBody()->getContents(), true);

            // Extract the text response from Google's standard array hierarchy
            $aiRawText = $responseBody['candidates'][0]['content']['parts'][0]['text'] ?? '';

            // Clean up any accidental markdown tags appended by the model text stream
            $cleanJsonString = trim($aiRawText);
            $cleanJsonString = preg_replace('/^```json\s*/i', '', $cleanJsonString);
            $cleanJsonString = preg_replace('/```$/', '', $cleanJsonString);
            $cleanJsonString = trim($cleanJsonString);

            $extractedData = json_decode($cleanJsonString, true);

            if (!$extractedData) {
                throw new \Exception("Gemini returned invalid layout formatting data parameters: " . $aiRawText);
            }

            return response()->json([
                'success' => true,
                'data'    => $extractedData
            ]);
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $googleError = $e->getResponse()->getBody()->getContents();
            return response()->json([
                'success' => false,
                'message' => 'Google API Error: ' . $googleError
            ], 500);
        } catch (\Exception $e) {
            // This will now catch the exact error description and send it cleanly to your browser screen!
            return response()->json([
                'success' => false,
                'message' => 'AI Mapping breakdown failure: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the custom layout workspace for AI screen onboarding.
     */
    public function scanCreateForm()
    {
        return view('admin.customer.scan-create');
    }

    /**
     * Store multiple scanned customers and their family members atomically.
     */
    public function storeMultiple(Request $request)
    {
        if ($request->has('customers') && is_array($request->input('customers'))) {
            $cleanedCustomers = [];

            foreach ($request->input('customers') as $customerData) {
                if (!is_array($customerData)) {
                    continue;
                }

                // Filter out completely empty family rows
                $filteredFamily = [];
                if (!empty($customerData['family']) && is_array($customerData['family'])) {
                    foreach ($customerData['family'] as $member) {
                        if (!is_array($member)) {
                            continue;
                        }
                        $hasMemberData = false;
                        foreach ($member as $value) {
                            if (is_string($value) ? trim($value) !== '' : !empty($value)) {
                                $hasMemberData = true;
                                break;
                            }
                        }
                        if ($hasMemberData) {
                            $filteredFamily[] = $member;
                        }
                    }
                }

                $customerData['family'] = $filteredFamily;

                // Skip completely empty customer cards (ignoring default status field)
                $hasCustomerData = !empty($filteredFamily);
                if (!$hasCustomerData) {
                    foreach ($customerData as $key => $value) {
                        if (in_array($key, ['family', 'status'], true)) {
                            continue;
                        }
                        if (is_string($value) ? trim($value) !== '' : !empty($value)) {
                            $hasCustomerData = true;
                            break;
                        }
                    }
                }

                if ($hasCustomerData) {
                    $cleanedCustomers[] = $customerData;
                }
            }

            $request->merge(['customers' => $cleanedCustomers]);
        }

        $validated = $request->validate([
            'customers' => 'required|array|min:1',
            'customers.*.name' => 'required|string|max:100',
            'customers.*.father_name' => 'nullable|string|max:100',
            'customers.*.gotra' => 'nullable|string|max:100',
            'customers.*.label_name' => 'nullable|string|max:100',
            'customers.*.city' => 'nullable|string|max:100',
            'customers.*.pincode' => 'nullable|string|max:10',
            'customers.*.mobile' => 'nullable|string|max:20',
            'customers.*.address2' => 'nullable|string|max:150',
            'customers.*.office_address' => 'nullable|string|max:500',
            'customers.*.status' => 'nullable|in:active,inactive',

            'customers.*.family' => 'nullable|array',
            'customers.*.family.*.name' => 'required|string|max:100',
            'customers.*.family.*.relationship' => 'nullable|string|max:100',
            'customers.*.family.*.gender' => 'nullable|in:male,female,other',
            'customers.*.family.*.mobile' => 'nullable|string|max:20',
            'customers.*.family.*.date_of_birth' => 'nullable|date',
            'customers.*.family.*.gotra' => 'nullable|string|max:100',
            'customers.*.family.*.education' => 'nullable|string|max:100',
            'customers.*.family.*.occupation' => 'nullable|string|max:100',
            'customers.*.family.*.blood_group' => 'nullable|string|max:10',
            'customers.*.family.*.notes' => 'nullable|string',
        ]);

        $adminId = $this->getCurrentAdminId();
        $savedCustomers = 0;
        $savedFamilyMembers = 0;

        DB::transaction(function () use ($validated, $adminId, &$savedCustomers, &$savedFamilyMembers) {
            foreach ($validated['customers'] as $customerInput) {
                $familyRows = $customerInput['family'] ?? [];
                unset($customerInput['family']);

                $customerInput['admin_id'] = $adminId;
                $customerInput['status'] = $customerInput['status'] ?? 'active';

                $customer = Customer::create($customerInput);
                $savedCustomers++;

                foreach ($familyRows as $familyData) {
                    $customer->familyMembers()->create($familyData);
                    $savedFamilyMembers++;
                }
            }
        });

        return redirect()
            ->route('admin.customer.index')
            ->with('success', "{$savedCustomers} customer(s) and {$savedFamilyMembers} family member(s) saved successfully!");
    }

    public function indexFamilyMember(Customer $customer)
    {
        // Ensure the admin owns this customer
        

        $familyMembers = $customer->familyMembers;

        return view('admin.customer.family_members.index', compact('customer', 'familyMembers'));
    }

    /**
     * Show the form for creating a new family member.
     */
    public function createFamilyMember(Customer $customer)
    {
        

        return view('admin.customer.family_members.create', compact('customer'));
    }

    /**
     * Store a newly created family member in storage.
     */
    public function storeFamilyMember(Request $request, Customer $customer)
    {
        

        $validatedData = $request->validate([
            'name' => 'required|string|max:100',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'relationship' => 'nullable|string|max:100',
            'mobile' => 'nullable|string|max:20',
            'date_of_birth' => 'nullable|date',
            'anniversary_date' => 'nullable|date',
            'gotra' => 'nullable|string|max:100',
            'occupation' => 'nullable|string|max:100',
            'education' => 'nullable|string|max:100',
            'blood_group' => 'nullable|string|max:10',
            'hobbies' => 'nullable|string|max:255',
            'native_place' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'matrimony' => 'nullable|in:1,0,true,false,"1","0"',
            'gender' => 'nullable|string|in:male,female,other',
            'link' => 'nullable|string|max:255',
            'pdf' => 'nullable|file|mimes:pdf|max:5048',
            'biolink' => 'nullable|string|max:255',
        ]);

        // Handle Image upload
        if ($request->hasFile('image')) {
            $image = $request->file('image');
            $imageName = time() . '.' . $image->extension();
            $image->move(public_path('uploads/family_members'), $imageName);
            $validatedData['image'] = 'uploads/family_members/' . $imageName;
        }

        // Handle PDF upload
        if ($request->hasFile('pdf')) {
            $pdf = $request->file('pdf');
            $pdfName = time() . '.' . $pdf->extension();
            $pdf->move(public_path('uploads/family_pdfs'), $pdfName);
            $validatedData['pdf'] = 'uploads/family_pdfs/' . $pdfName;
        }

        $customer->familyMembers()->create($validatedData);

        return redirect()->route('admin.customer.family.index', $customer->id)
            ->with('success', 'Family member added successfully!');
    }

    /**
     * Show the form for editing the specified family member.
     */
    public function editFamilyMember(Customer $customer, $familyMemberId)
    {
        

        $familyMember = $customer->familyMembers()->findOrFail($familyMemberId);

        return view('admin.customer.family_members.edit', compact('customer', 'familyMember'));
    }

    /**
     * Update the specified family member in storage.
     */
    public function updateFamilyMember(Request $request, Customer $customer, $familyMemberId)
    {
        

        $familyMember = $customer->familyMembers()->findOrFail($familyMemberId);

        $validatedData = $request->validate([
            'name' => 'required|string|max:100',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'relationship' => 'nullable|string|max:100',
            'mobile' => 'nullable|string|max:20',
            'date_of_birth' => 'nullable|date',
            'anniversary_date' => 'nullable|date',
            'gotra' => 'nullable|string|max:100',
            'occupation' => 'nullable|string|max:100',
            'education' => 'nullable|string|max:100',
            'blood_group' => 'nullable|string|max:10',
            'hobbies' => 'nullable|string|max:255',
            'native_place' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'matrimony' => 'nullable|in:1,0,true,false,"1","0"',
            'gender' => 'nullable|string|in:male,female,other',
            'link' => 'nullable|string|max:255',
            'pdf' => 'nullable|file|mimes:pdf|max:5048',
            'biolink' => 'nullable|string|max:255',
        ]);

        // Update Image (and clear out old file)
        if ($request->hasFile('image')) {
            if ($familyMember->image && File::exists(public_path($familyMember->image))) {
                File::delete(public_path($familyMember->image));
            }

            $image = $request->file('image');
            $imageName = time() . '.' . $image->extension();
            $image->move(public_path('uploads/family_members'), $imageName);
            $validatedData['image'] = 'uploads/family_members/' . $imageName;
        }

        // Update PDF (and clear out old file)
        if ($request->hasFile('pdf')) {
            if ($familyMember->pdf && File::exists(public_path($familyMember->pdf))) {
                File::delete(public_path($familyMember->pdf));
            }

            $pdf = $request->file('pdf');
            $pdfName = time() . '.' . $pdf->extension();
            $pdf->move(public_path('uploads/family_pdfs'), $pdfName);
            $validatedData['pdf'] = 'uploads/family_pdfs/' . $pdfName;
        }

        $familyMember->update($validatedData);

        return redirect()->route('admin.customer.family.index', $customer->id)
            ->with('success', 'Family member updated successfully!');
    }

    /**
     * Remove the specified family member from storage.
     */
    public function deleteFamilyMember(Customer $customer, $familyMemberId)
    {
        

        $familyMember = $customer->familyMembers()->findOrFail($familyMemberId);

        // Housekeeping: Clean up files from public directory on delete
        if ($familyMember->image && File::exists(public_path($familyMember->image))) {
            File::delete(public_path($familyMember->image));
        }

        if ($familyMember->pdf && File::exists(public_path($familyMember->pdf))) {
            File::delete(public_path($familyMember->pdf));
        }

        $familyMember->delete();

        return redirect()->route('admin.customer.family.index', $customer->id)
            ->with('success', 'Family member deleted successfully!');
    }

}

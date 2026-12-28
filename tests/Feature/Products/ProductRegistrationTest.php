<?php

namespace Tests\Feature\Products;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Company;
use App\Models\Concentration;
use App\Models\Country;
use App\Models\InventoryStock;
use App\Models\Manufacturer;
use App\Models\MeasurementUnit;
use App\Models\PharmaceuticalForm;
use App\Models\PointOfSale;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductType;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\IngredientCatalog;
use App\Services\SaleService;
use App\Services\VariantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Tests\Feature\Pos\Concerns\PostsAsCashier;

class ProductRegistrationTest extends TestCase
{
    use RefreshDatabase, PostsAsCashier;

    public function test_medicine_shortcut_preselects_medicine_without_changing_regular_creation(): void
    {
        $data = $this->setupForm();
        $medicine = ProductType::whereCompanyId(auth()->user()->company_id)->whereCode('MEDICINE')->sole();
        $url = route('products.create', ['medicine' => 1]);
        $this->get(route('products.index'))->assertOk()->assertSee($url);
        foreach ([$url => $medicine->id, route('products.create') => $data['product_type_id']] as $page => $expected) {
            $html = $this->get($page)->assertOk()->getContent();
            $document = new \DOMDocument;
            @$document->loadHTML($html);
            $this->assertSame((string) $expected, (new \DOMXPath($document))->evaluate('string(//select[@id="product_type_id"]/option[@selected]/@value)'));
        }
    }

    public function test_product_wizard_validates_without_writing_until_confirmation(): void
    {
        $data = $this->setupForm();
        $preview = route('products.preview.store');
        $headers = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->get(route('products.create'))->assertOk()->assertSee($preview)
            ->assertSee('data-product-wizard', false)->assertSee('data-product-review', false);
        $this->postJson($preview, [])->assertJsonValidationErrors(['name', 'category_id']);
        $this->postJson($preview, ['name' => $data['name'], 'category_id' => $data['category_id'],
            'product_type_id' => $data['product_type_id']])->assertOk()->assertJsonPath('success', true);
        $this->postJson($preview, array_replace_recursive($data, ['variant' => ['price' => -1]]))->assertJsonValidationErrors('price');
        $this->postJson($preview, array_replace_recursive($data, ['variant' => ['blister' => 12]]))->assertJsonValidationErrors('variant');
        $this->postJson($preview, $data)->assertOk();
        $this->assertDatabaseCount('products', 0);
        $this->postJson(route('products.store'), $data, $headers)->assertCreated()->assertJsonPath('redirect_url', route('products.index'));
        $product = Product::sole();
        $this->get(route('products.edit', $product))->assertOk()->assertSee(route('products.preview.update', $product));
        $data['name'] = 'Nombre editado';
        $this->putJson(route('products.preview.update', $product), $data)->assertOk();
        $this->assertSame('Producto', $product->refresh()->name);
        $this->putJson(route('products.update', $product), $data, $headers)->assertOk()->assertJsonPath('redirect_url', route('products.index'));
        $this->assertSame('Nombre editado', $product->refresh()->name);
    }

    public function test_service_preview_and_save_without_inventory(): void
    {
        $data = $this->setupForm();
        $data['product_type_id'] = ProductType::whereCompanyId(auth()->user()->company_id)->whereCode('SERVICE')->sole()->id;
        $data['variant'] = ['price' => 15];
        $this->postJson(route('products.preview.store'), $data)->assertOk();
        $this->assertDatabaseCount('products', 0);
        $this->postJson(route('products.store'), $data, ['X-Requested-With' => 'XMLHttpRequest'])->assertCreated();
        $variant = Product::sole()->variants()->sole();
        $this->assertTrue((bool) $variant->ready);
        $this->assertNull($variant->packs()->sole()->measurement_unit_id);
    }

    public function test_fractional_sale_requires_box_as_purchase_unit(): void
    {
        $data = $this->setupForm();
        $data['variant']['purchase_id'] = $data['variant']['base_id'];
        $this->postJson(route('products.store'), $data)->assertJsonValidationErrors('variant')
            ->assertSee('La venta fraccionada requiere que la unidad de compra sea caja.');
        $this->assertDatabaseCount('products', 0);

        $data['variant']['purchase_id'] = MeasurementUnit::whereCompanyId(auth()->user()->company_id)->whereAbbreviation('cj')->sole()->id;
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $this->assertTrue((bool) Product::sole()->variants()->sole()->fractional);
    }

    private function setupForm(): array
    {
        $company = Company::factory()->create();
        $user = User::factory()->for($company)->create();
        foreach (['products.create', 'products.update', 'products.view', 'purchases.create', 'pos.access'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->actingAs($user);
        foreach (['und', 'bl', 'cj'] as $abbr) {
            $units[$abbr] = MeasurementUnit::factory()->for($company)->create(['abbreviation' => $abbr, 'type' => $abbr === 'und' ? 'Cantidad' : 'Empaque']);
        }

        return ['name' => 'Producto', 'category_id' => Category::factory()->for($company)->create()->id,
            'product_type_id' => ProductType::whereCompanyId($company->id)->whereCode('STANDARD')->sole()->id,
            'variant' => ['base_id' => $units['und']->id, 'price' => '2.50', 'barcode' => '000123', 'purchase_id' => $units['cj']->id,
                'fractional' => 1, 'box' => 100, 'blister' => 10, 'box_price' => '230.00', 'codes' => ['box' => '488, 489'],
                'prices' => [['kind' => 'box', 'name' => 'Mayorista', 'price' => 220]]]];
    }

    public function test_registration_purchase_link_update_and_duplicate_rollback(): void
    {
        $data = $this->setupForm();
        $this->get(route('products.create'))->assertOk()->assertSee('data-ingredient data-tom-select', false);
        $company = auth()->user()->company;
        $branch = Branch::factory()->for($company)->create();
        $warehouse = Warehouse::factory()->for($branch)->create();
        $location = $warehouse->locations()->create(['name' => 'A', 'levels' => 1]);
        $data['variant']['branches'] = [['branch_id' => $branch->id, 'warehouse_location_id' => $location->id, 'location_level' => 1, 'minimum' => 2]];
        $invalid = $data;
        $invalid['variant']['branches'][0]['location_level'] = 2;
        $this->post(route('products.store'), $invalid)->assertSessionHasErrors('variant');
        $invalid['variant']['branches'][0]['location_level'] = null;
        $this->post(route('products.store'), $invalid)->assertSessionHasErrors('variant');
        $this->post(route('products.store'), $data + ['income' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::sole();
        $variant = $product->variants()->sole();
        $this->assertTrue((bool) $variant->ready);
        $this->assertSame(2, $variant->settings()->sole()->minimum);
        $this->assertSame(1, $variant->settings()->sole()->location_level);
        $this->assertEqualsCanonicalizing([1, 10, 100], $variant->packs->pluck('units_per_package')->all());
        $this->assertEquals(25, $variant->packs->firstWhere('kind', 'blister')->sale_price);
        $box = $variant->packs->firstWhere('kind', 'box');
        $this->assertEquals(230, $box->sale_price);
        $this->assertEquals(220, $box->prices()->sole()->price);
        $catalog = $this->getJson(route('purchases.catalog', ['warehouse' => $warehouse->id]))->assertOk();
        $option = collect($catalog->json('options'))->firstWhere('presentation', $box->presentation_id);
        $this->assertSame($box->unit->name, $option['packName']);
        $this->assertSame($variant->packs->firstWhere('kind', 'base')->unit->name, $option['baseName']);
        $this->assertEquals(230, $option['salePrice']);
        $this->assertEquals(2.5, $option['baseSalePrice']);
        $this->assertNull($option['lastCost']);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->get(route('purchases.create', ['product_id' => $product->id, 'presentation_id' => $box->presentation_id]))->assertOk()->assertSee('Producto');
        $this->get(route('products.edit', $product))->assertOk()->assertDontSee('Configuración avanzada')->assertDontSee('Mayorista');
        $basic = $data;
        unset($basic['variant']['prices'], $basic['variant']['codes']);
        $basic['variant']['barcode'] = '000124';
        $this->put(route('products.update', $product), $basic)->assertSessionHasNoErrors();
        $this->assertEquals(220, $box->prices()->sole()->price);
        $catalog = $this->getJson(route('purchases.catalog', ['warehouse' => $warehouse->id]))->assertOk();
        $option = collect($catalog->json('options'))->firstWhere('presentation', $box->presentation_id);
        $this->assertSame($box->unit->name, $option['packName']);
        $this->assertSame($variant->packs->firstWhere('kind', 'base')->unit->name, $option['baseName']);
        $this->assertEquals(230, $option['salePrice']);
        $this->assertEquals(2.5, $option['baseSalePrice']);
        $this->assertNull($option['lastCost']);
        $this->assertDatabaseHas('product_barcodes', ['code' => '000124']);
        $this->assertSame(['488', '489'], $box->codes()->pluck('code')->all());
        $this->getJson(route('products.lookup', ['code' => '489']))->assertJsonPath('duplicate', 'Producto');
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->postJson(route('products.store'), $data)->assertUnprocessable();
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_barcodes', 3);
        $data['variant'] = ['new' => 1, 'name' => 'Otra', 'price' => 3, 'base_id' => $data['variant']['base_id']];
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertCount(2, $product->variants);
        $this->get(route('products.show', $product))->assertOk()->assertSee('Otra');
    }

    public function test_commercial_variants_start_with_the_first_variants_defaults_and_keep_their_own_packs(): void
    {
        $data = $this->setupForm();
        $company = auth()->user()->company_id;
        Country::initialize();
        $labs = collect(['SAE', 'Bagó'])->map(fn ($name) => Manufacturer::create([
            'name' => $name, 'company_id' => $company, 'country_id' => Country::whereCode('BO')->sole()->id, 'active' => true,
        ]));
        $data['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $data['name'] = 'Marca SAE';
        $data['manufacturer_id'] = $labs[0]->id;
        $data['variant'] += ['dispensing' => 'Venta libre',
            'pharmaceutical_form_id' => PharmaceuticalForm::whereCompanyId($company)->whereName('Cápsula')->sole()->id,
            'components' => [['ingredient' => 'Paracetamol', 'concentration_id' => Concentration::whereCompanyId($company)->whereName('20 mg')->sole()->id]]];
        $data['commercial_editor'] = 1;
        $response = $this->post(route('products.store'), $data + ['add_commercial' => 1])->assertSessionHasNoErrors();
        $first = Product::sole()->variants()->sole();
        $formulation = $first->medicine_formulation_id;
        $this->assertNotNull($formulation);
        $url = route('products.edit', ['product' => $first->product_id, 'new_variant' => 1, 'commercial_for' => $formulation, 'step' => 3]);
        $response->assertRedirect($url);
        $commercialPage = $this->get($url)->assertOk();
        $commercialPage->assertSee('Datos comerciales')->assertSee('SAE')
            ->assertSee('<span class="badge bg-primary-lt">Actual</span>', false)
            ->assertSee('Forma y concentración:')->assertSee('data-selected-formulation', false)
            ->assertDontSee('Organiza el medicamento, su presentación y sus datos de venta.')
            ->assertSee('Variantes comerciales de esta formulación')->assertSee('list-group-item', false)
            ->assertSee('name="variant[medicine_formulation_id]" value="'.$formulation.'"', false)
            ->assertSee('name="variant[barcode]" value=""', false)
            ->assertSee('name="variant[id]" value=""', false)->assertSee('name="name" value="Marca SAE"', false)
            ->assertSee('medicine-wizard__title">Paracetamol</h2>', false);
        $document = new \DOMDocument;
        @$document->loadHTML($commercialPage->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//select[@name="manufacturer_id"]/option[@selected]')->length);
        foreach (['purchase_id', 'base_id'] as $unit) {
            $this->assertSame((string) $data['variant'][$unit], $xpath->evaluate('string(//select[@name="variant['.$unit.']"]/option[@selected]/@value)'));
        }
        foreach (['price', 'box', 'blister', 'box_price'] as $key) {
            $this->assertEquals($data['variant'][$key], $xpath->evaluate('string(//input[@name="variant['.$key.']"]/@value)'));
        }
        $this->assertSame(1, $xpath->query('//input[@name="variant[fractional]" and @checked]')->length);
        foreach (['purchase_id', 'base_id', 'price', 'fractional', 'box', 'batch', 'expiration'] as $field) {
            $this->assertSame(1, $xpath->query('//*[@data-wizard-stage="3"]//*[@name="variant['.$field.']"]')->length);
            $this->assertSame(0, $xpath->query('//*[@data-wizard-stage="4"]//*[@name="variant['.$field.']"]')->length);
        }
        $this->assertSame(1, $xpath->query('//*[@data-nonmedicine-pack-templates and @hidden]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-wizard-next and @type="submit" and @name="continue_step"]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-medicine-wizard]//button[@data-wizard-save and @type="submit"]')->length);
        $data['manufacturer_id'] = $labs[1]->id;
        $data['name'] = 'Marca Bagó';
        $data['variant'] = ['new' => 1, 'medicine_formulation_id' => $formulation, 'dispensing' => 'Venta libre',
            'base_id' => $data['variant']['base_id'], 'purchase_id' => $data['variant']['purchase_id'], 'price' => 4, 'barcode' => 'BAGO-01', 'fractional' => 1,
            'box' => 20, 'box_price' => 70, 'codes' => ['box' => 'BAGO-20']];
        $this->put(route('products.update', $first->product_id), $data + ['commercial_formulation' => $formulation])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('products', 1);
        $second = Product::sole()->variants()->whereKeyNot($first->id)->sole();
        $this->assertSame('Marca Bagó', $second->commercial_name);
        $this->get($url)->assertOk()->assertSee('name="name" value="Marca SAE"', false)
            ->assertSee('name="variant[box]" value="100"', false);
        $this->assertSame($labs[1]->id, $second->manufacturer_id);
        $this->assertSame($first->product_id, $second->product_id);
        $this->assertSame($formulation, $second->medicine_formulation_id);
        $this->assertEquals(100, $first->packs->firstWhere('kind', 'box')->units_per_package);
        $this->assertEquals(230, $first->packs->firstWhere('kind', 'box')->sale_price);
        $this->assertEquals(20, $second->packs->firstWhere('kind', 'box')->units_per_package);
        $this->assertEquals(70, $second->packs->firstWhere('kind', 'box')->sale_price);
        $summary = $this->get(route('products.edit', ['product' => $first->product_id, 'step' => 4]))->assertOk();
        $summary->assertSee('Resumen del medicamento')->assertSee('data-wizard-initial="4"', false)
            ->assertSee('data-wizard-finish', false)->assertSee('Terminar')->assertSee('Marca SAE')->assertSee('Marca Bagó')
            ->assertSee('Bs 2,50')->assertSee('Bs 4,00');
        $summaryDocument = new \DOMDocument;
        @$summaryDocument->loadHTML($summary->getContent());
        $summaryXpath = new \DOMXPath($summaryDocument);
        $this->assertSame(1, $summaryXpath->query('//*[@data-summary-form]')->length);
        $this->assertSame(2, $summaryXpath->query('//*[@data-summary-form]//*[@data-summary-commercial]')->length);
        $purchase = $first->packs()->where('is_default_purchase', true)->sole();
        $this->assertSame(1, $summaryXpath->query('//a[normalize-space()="Ingresar inventario" and @target="_blank" and @href="'.route('purchases.create', ['product_id' => $first->product_id, 'presentation_id' => $purchase->presentation_id, 'from_summary' => 1]).'"]')->length);
        $this->get(route('products.edit', [$first->product_id, 'step' => 3]))->assertOk()
            ->assertSee($url)->assertSee('Variantes comerciales de esta formulación')->assertSee('Bagó')
            ->assertSee('data-commercial-dialog', false)->assertSee('data-commercial-current>Editar', false)
            ->assertSee('data-open-commercial href="'.e($url).'"', false)
            ->assertSee('data-switch-variant data-commercial-edit', false)
            ->assertSee('BAGO-20')->assertSee('230.00')->assertSee('70.00')
            ->assertSee(route('products.edit', [$second->product_id, 'variant' => $second->id, 'step' => 3]))
            ->assertDontSee('Presentaciones y precios');
        $this->get(route('products.edit', [$second->product_id, 'variant' => $second->id, 'step' => 3]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('name="variant[id]" value="'.$second->id.'"', false)->assertSee('value="Marca Bagó"', false);
        $lookup = route('products.lookup', ['commercial_for' => $formulation, 'product' => $first->product_id]);
        $html = $this->getJson($lookup)->assertOk()->assertSee('BAGO-20')->json('html');
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $this->assertSame(2, $xpath->query('//button[@data-view-packs]')->length);
        $this->assertSame(2, $xpath->query('//dialog[@data-saved-packs]//table')->length);
        $this->assertSame(1, $xpath->query('//dialog[@aria-labelledby="saved-packs-'.$second->id.'"]//td[contains(., "BAGO-20")]')->length);
        $data['name'] = 'Otra forma';
        $data['variant'] = ['new' => 1, 'dispensing' => 'Venta libre',
            'pharmaceutical_form_id' => PharmaceuticalForm::whereCompanyId($company)->where('id', '!=', $first->pharmaceutical_form_id)->firstOrFail()->id,
            'components' => [['ingredient' => 'Paracetamol', 'concentration_id' => Concentration::whereCompanyId($company)->whereName('20 mg')->sole()->id]]];
        $this->put(route('products.update', $first->product_id), $data)->assertSessionHasNoErrors();
        $this->get(route('products.edit', ['product' => $first->product_id, 'step' => 2]))->assertOk()
            ->assertViewHas('existingMedicineVariants', fn ($forms) => $forms->count() === 2);
        $this->assertDatabaseCount('products', 1);
        $otherForm = Product::sole()->variants()->whereNotNull('medicine_formulation_id')->where('medicine_formulation_id', '!=', $formulation)->sole();
        $otherUrl = route('products.edit', ['product' => $first->product_id, 'new_variant' => 1, 'commercial_for' => $otherForm->medicine_formulation_id, 'step' => 3]);
        $this->get($otherUrl)->assertOk()->assertSee('name="commercial_formulation" value="'.$otherForm->medicine_formulation_id.'"', false)
            ->assertSeeInOrder([$otherForm->form->name, 'badge bg-primary-lt">Actual</span>'], false);
        $data['commercial_formulation'] = $otherForm->medicine_formulation_id;
        $data['name'] = 'Marca de otra forma';
        $data['variant'] = ['new' => 1, 'medicine_formulation_id' => $formulation, 'dispensing' => 'Venta libre'];
        $this->put(route('products.update', $first->product_id), $data)->assertSessionHasNoErrors();
        $created = Product::sole()->variants()->where('commercial_name', 'Marca de otra forma')->sole();
        $this->assertSame($otherForm->medicine_formulation_id, $created->medicine_formulation_id);
        $this->assertSame($otherForm->pharmaceutical_form_id, $created->pharmaceutical_form_id);
        $data['name'] = 'Variante guardada por AJAX';
        $data['save_variant'] = 1;
        $response = $this->putJson(route('products.update', $first->product_id), $data, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $savedVariant = Product::sole()->variants()->where('commercial_name', $data['name'])->sole();
        $response->assertJsonPath('next_url', route('products.edit', ['product' => $first->product_id, 'variant' => $savedVariant->id, 'step' => 3]));
        $this->get($response->json('next_url'))->assertOk()->assertSee('name="variant[new]" value="0"', false);
        $summary = $this->get(route('products.edit', ['product' => $first->product_id, 'step' => 4]))->assertOk();
        $summaryDocument = new \DOMDocument;
        @$summaryDocument->loadHTML($summary->getContent());
        $summaryXpath = new \DOMXPath($summaryDocument);
        $this->assertSame(2, $summaryXpath->query('//*[@data-summary-form]')->length);
        $this->assertSame(5, $summaryXpath->query('//*[@data-summary-form]//*[@data-summary-commercial]')->length);
        $other = User::factory()->for(Company::factory())->create();
        $other->givePermissionTo(['products.create', 'products.update', 'products.view']);
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->getJson($lookup)->assertNotFound();
    }

    public function test_medicine_first_step_saves_by_ajax_and_returns_the_second_step(): void
    {
        $data = $this->setupForm();
        $data['product_type_id'] = ProductType::whereCompanyId(auth()->user()->company_id)->whereCode('MEDICINE')->sole()->id;
        $data['name'] = '';
        $data['variant'] = ['components' => [['ingredient' => 'Zinc']]];
        $data['continue_step'] = 2;
        $headers = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
        $response = $this->post(route('products.store'), $data, $headers)->assertOk()->assertJsonPath('success', true);
        $product = Product::sole();
        $variant = $product->variants()->sole();
        $url = route('products.edit', ['product' => $product, 'variant' => $variant, 'step' => 2]);
        $response->assertJsonPath('next_url', $url);
        $this->get($url)->assertOk()->assertSee('data-wizard-initial="2"', false);
        $data['variant']['id'] = $variant->id;
        $this->put(route('products.update', $product), $data, $headers)->assertOk()->assertJsonPath('next_url', $url);
        $this->assertSame(1, $product->variants()->count());
    }

    public function test_new_medicine_lists_commercial_variants_for_form_ids_submitted_as_text(): void
    {
        $data = $this->setupForm();
        $company = auth()->user()->company_id;
        $form = PharmaceuticalForm::whereCompanyId($company)->firstOrFail()->id;
        $strength = Concentration::whereCompanyId($company)->firstOrFail()->id;
        $data['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $data['commercial_editor'] = '1';
        $data['name'] = 'Marca inicial';
        $data['variant'] = ['pharmaceutical_form_id' => (string) $form,
            'components' => [['ingredient' => 'Zinc', 'concentration_id' => (string) $strength]]];
        $headers = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
        $this->post(route('products.store'), $data + ['continue_step' => '3'], $headers)->assertOk();
        $product = Product::sole();
        $first = $product->variants()->sole();
        $formulation = $first->medicine_formulation_id;
        $row = \DB::table('medicine_formulations')->where('id', $formulation);
        $identity = fn ($id) => hash('sha256', json_encode([$id, [['zinc', $strength]]]));
        $this->assertSame($identity($form), $row->value('identity'));
        $row->update(['identity' => $identity((string) $form)]);
        $data['commercial_formulation'] = (string) $formulation;
        $data['variant'] = ['new' => '1'];
        $data['name'] = 'Marca nueva';
        $response = $this->put(route('products.update', $product), $data + ['save_variant' => '1'], $headers)->assertOk();
        $this->assertSame(2, $product->variants()->where('medicine_formulation_id', $formulation)->count());
        $this->get($response->json('next_url'))->assertOk()->assertViewHas('commercials', fn ($items) =>
            $items->pluck('commercial_name')->all() === ['Marca inicial', 'Marca nueva']);
        $this->getJson(route('products.lookup', ['commercial_for' => $formulation, 'product' => $product->id]))
            ->assertOk()->assertSee('Marca inicial')->assertSee('Marca nueva');
    }

    public function test_medicine_accepts_an_independent_generic_name(): void
    {
        $data = $this->setupForm();
        $company = auth()->user()->company_id;
        $data['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $data['commercial_editor'] = 1;
        $data['name'] = 'Marca comercial';
        $data['generic_name'] = 'Nombre genérico propio';
        $data['variant']['components'] = [['ingredient' => 'Activo distinto']];
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        $this->assertSame('Nombre genérico propio', $product->name);
        $this->assertSame('Marca comercial', $product->variants()->sole()->commercial_name);
        $this->assertSame('Activo distinto', $product->variants()->sole()->components()->sole()->ingredient);
        $this->get(route('products.edit', $product))->assertOk()->assertSee('Nombre genérico del medicamento')->assertSee('Nombre genérico propio');
        $data['generic_name'] = 'Nombre genérico editado';
        $data['name'] = 'Marca modificada';
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame('Nombre genérico editado', $product->refresh()->name);
        $this->assertSame('Marca modificada', $product->variants()->sole()->commercial_name);
        $data['generic_name'] = '';
        $this->putJson(route('products.update', $product), $data)->assertJsonValidationErrors('generic_name');
    }

    public function test_generic_draft_uses_ingredients_until_a_commercial_name_is_entered(): void
    {
        $data = $this->setupForm();
        $company = auth()->user()->company_id;
        $data['name'] = '';
        $data['variant'] = ['components' => [['ingredient' => 'Activo A'], ['ingredient' => 'Activo B']]];
        $this->postJson(route('products.store'), $data)->assertJsonValidationErrors('name');
        $data['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $this->post(route('products.store'), $data + ['continue_step' => 2])->assertSessionHasNoErrors();
        $product = Product::sole();
        $this->assertSame('Activo A + Activo B', $product->name);
        $this->get(route('products.edit', [$product, 'step' => 3]))->assertOk()
            ->assertSee('data-wizard-stage="3" data-product-name', false)
            ->assertDontSee('Para un genérico, deja el campo vacío.')
            ->assertSee('>Genérico</option>', false);
        $data['name'] = 'Nombre propio';
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame('Nombre propio', $product->refresh()->name);
        unset($data['name']);
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame('Nombre propio', $product->refresh()->name);
        $data['name'] = '';
        array_pop($data['variant']['components']);
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame('Activo A', $product->refresh()->name);
    }

    public function test_quick_ingredient_creation_is_scoped_and_rejects_duplicates(): void
    {
        $this->setupForm();
        $company = auth()->user()->company_id;
        $url = route('products.ingredients.store');
        $this->get(route('products.create'))->assertOk()->assertSee('data-quick="ingredient"', false)
            ->assertSee('Descripción (opcional)')->assertSee($url);
        $this->postJson($url, ['name' => 'Activo   especial', 'description' => 'Texto de prueba'])
            ->assertCreated()->assertJsonPath('data.name', 'Activo especial')->assertJsonPath('data.source', 'Propio');
        $this->assertDatabaseHas('active_ingredients', ['company_id' => $company, 'description' => 'Texto de prueba']);
        $this->getJson(route('products.lookup', ['liname' => 1, 'ingredients' => 1]))
            ->assertOk()->assertJsonFragment(['description' => 'Texto de prueba']);
        foreach (['ACTIVO ESPECIAL', 'Abacavir', '  '] as $name) {
            $this->postJson($url, compact('name'))->assertJsonValidationErrors('name');
        }
        $this->assertDatabaseCount('active_ingredients', 1);
        $other = User::factory()->for(Company::factory())->create();
        $this->actingAs($other)->postJson($url, ['name' => 'Activo especial'])->assertForbidden();
        $other->givePermissionTo('products.create');
        $this->postJson($url, ['name' => 'Activo especial'])->assertCreated();
        $this->getJson(route('products.lookup', ['liname' => 1, 'ingredients' => 1]))
            ->assertOk()->assertJsonMissing(['description' => 'Texto de prueba']);
    }

    public function test_ingredient_catalog_reuses_company_names_and_keeps_liname_separate(): void
    {
        $data = $this->setupForm();
        $company = auth()->user()->company_id;
        $data['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $data['variant']['components'] = [['ingredient' => 'Activo   propio'], ['ingredient' => 'ACTIVO propio']];
        $this->post(route('products.store'), $data)->assertSessionHasErrors('variant');
        $this->assertDatabaseCount('active_ingredients', 0);

        array_pop($data['variant']['components']);
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('active_ingredients', ['company_id' => $company, 'name' => 'Activo propio']);
        $this->assertDatabaseHas('variant_components', ['ingredient' => 'Activo propio']);
        $catalog = app(IngredientCatalog::class);
        $this->assertSame('Activo propio', $catalog->remember($company, ' ACTIVO PROPIO '));
        $this->assertContains(['name' => 'Activo propio', 'source' => 'Propio'], $catalog->options($company));
        $this->assertNotContains('Activo propio', array_column($catalog->options(Company::factory()->create()->id), 'name'));
        $liname = collect($catalog->options($company))->firstWhere('source', 'LINAME')['name'];
        $this->assertSame($liname, $catalog->remember($company, mb_strtoupper($liname)));
        $this->assertDatabaseCount('active_ingredients', 1);
        $this->get(route('products.create'))->assertOk()->assertDontSee('Activo propio');
        $this->getJson(route('products.lookup', ['liname' => 1, 'ingredients' => 1]))->assertOk()
            ->assertJsonFragment(['name' => 'Activo propio', 'source' => 'Propio'])
            ->assertJsonFragment(['name' => $liname, 'source' => 'LINAME']);
    }

    public function test_medicine_accepts_optional_registration_and_blocks_an_expired_date(): void
    {
        $data = $this->setupForm();
        $company = auth()->user()->company_id;
        $data['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $data['variant'] += ['batch' => 0, 'expiration' => 0, 'dispensing' => 'Con receta', 'components' => [
            ['ingredient' => 'A', 'concentration_id' => Concentration::whereCompanyId($company)->firstOrFail()->id]],
            'pharmaceutical_form_id' => PharmaceuticalForm::whereCompanyId($company)->firstOrFail()->id,
            'registration' => 'XYZ', 'valid_until' => today()->addDay()->toDateString()];
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        $variant = $product->variants()->sole();
        $this->assertSame('FEFO', $variant->rotation);
        $this->assertTrue((bool) $variant->batch);
        $this->assertTrue($product->variants()->sellable()->exists());
        $this->get(route('products.edit', $product))->assertOk()
            ->assertSee('<select name="variant[dispensing]"', false)
            ->assertDontSee('Registro sanitario')
            ->assertDontSee('variant[registration]', false)
            ->assertDontSee('variant[valid_until]', false)
            ->assertDontSee('variant[verified]', false);
        unset($data['variant']['registration'], $data['variant']['valid_until']);
        $data['variant']['price'] = '4.00';
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertTrue($product->variants()->sellable()->exists());
        $this->travel(2)->days();
        $this->assertFalse($product->variants()->sellable()->exists());
    }

    public function test_foreign_units_and_restricted_fractionation_are_rejected(): void
    {
        $data = $this->setupForm();
        $data['variant']['base_id'] = MeasurementUnit::factory()->create()->id;
        $this->postJson(route('products.store'), $data)->assertUnprocessable();
        $data['product_type_id'] = ProductType::whereCompanyId(auth()->user()->company_id)->whereCode('SERVICE')->sole()->id;
        $data['variant'] = ['price' => 5, 'fractional' => 1];
        $this->postJson(route('products.store'), $data)->assertUnprocessable();
        $this->assertDatabaseCount('products', 0);
        unset($data['variant']['fractional']);
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $this->assertTrue(Product::sole()->variants()->sellable()->exists());
    }

    public function test_fractional_pos_opens_only_required_packs_and_rolls_back_overselling(): void
    {
        $form = $this->setupForm();
        $user = auth()->user();
        $company = $user->company_id;
        $branch = Branch::factory()->create(['company_id' => $company]);
        $warehouse = Warehouse::factory()->for($branch)->create();
        $pos = PointOfSale::factory()->for($branch)->create(['warehouse_id' => $warehouse->id]);
        $pos->users()->sync([$user->id]);
        CashRegister::factory()->create(['point_of_sale_id' => $pos->id, 'branch_id' => $branch->id, 'user_id' => $user->id, 'status' => 'open']);
        $form['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $form['variant'] += ['dispensing' => 'Con receta', 'components' => [['ingredient' => 'A', 'concentration_id' => Concentration::whereCompanyId($company)->firstOrFail()->id]], 'pharmaceutical_form_id' => PharmaceuticalForm::whereCompanyId($company)->firstOrFail()->id];
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $product = Product::sole();
        $packs = $product->packs->keyBy('kind');
        $item = ['product_id' => $product->id, 'presentation_id' => $packs['box']->presentation_id, 'package_quantity' => 1, 'unit_price' => 10];
        $purchase = ['warehouse_id' => $warehouse->id, 'purchase_date' => today()->toDateString(), 'items' => [$item]];
        $this->postJson(route('purchases.store'), $purchase)->assertJsonValidationErrors('items.0.batch_number');
        $purchase['items'][0] += ['batch_number' => 'L01', 'expires_on' => today()->addYear()->toDateString()];
        $this->post(route('purchases.store'), $purchase)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_details', ['batch_number' => 'L01', 'quantity' => 100]);
        $user->givePermissionTo(Permission::findOrCreate('inventory.view'));
        $this->get(route('products.variants', $product))->assertOk()->assertSee('100 und');
        $status = route('products.variants.status', [$product, $product->variants()->sole()]);
        $this->patch($status, ['active' => 0])->assertRedirect();
        $this->postJson(route('purchases.store'), $purchase)->assertUnprocessable();
        $this->assertSame(100, (int) InventoryStock::sum('quantity'));
        $this->patch($status, ['active' => 1])->assertRedirect();
        $response = $this->get(route('pos.index'))->assertOk();
        $options = collect($response->viewData('stockAvailability')[$product->id]['presentations'])->keyBy('id');
        $base = $packs['base']->presentation_id;
        $blister = $packs['blister']->presentation_id;
        $lot = $options[$base]['lots'][0];
        $this->assertSame('L01', $lot['number']);
        $this->assertSame('General', $lot['location']);
        $this->assertSame(today()->addYear()->format('d/m/Y'), $lot['expiry']);
        $this->assertSame(100, $lot['available']);
        $this->assertEquals(100, $options[$base]['packages']);
        $this->assertEquals(10, $options[$blister]['packages']);
        $this->assertEquals(25, $options[$blister]['price']);
        $units = ['presentation_id' => $base, 'package_quantity' => 3, 'unit_price' => 2.5] + $item;
        $strip = ['presentation_id' => $blister, 'unit_price' => 25] + $item;
        $this->postJsonAsCashier(route('pos.sales.store'), ['items' => [$units, ['package_quantity' => 10] + $strip]])->assertJsonValidationErrors('items');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->postAsCashier(route('pos.sales.store'), ['items' => [$units, $strip]])->assertSessionHasNoErrors();
        $batch = ProductBatch::sole();
        $this->assertDatabaseHas('inventory_stock', ['product_batch_id' => $batch->id, 'presentation_id' => $base, 'quantity' => 7]);
        $this->assertDatabaseHas('inventory_stock', ['product_batch_id' => $batch->id, 'presentation_id' => $blister, 'quantity' => 80]);
        $this->assertDatabaseHas('sales', ['total' => 32.50]);
        $this->assertEquals(87, InventoryStock::sum('quantity'));
    }

    public function test_receiving_a_box_then_selling_a_blister_without_registration(): void
    {
        $form = $this->setupForm();
        $user = auth()->user();
        $company = $user->company_id;
        $user->givePermissionTo(Permission::findOrCreate('inventory.movements'));
        $branch = Branch::factory()->create(['company_id' => $company]);
        $warehouse = Warehouse::factory()->for($branch)->create();
        $pos = PointOfSale::factory()->for($branch)->create(['warehouse_id' => $warehouse->id]);
        $pos->users()->sync([$user->id]);
        CashRegister::factory()->create(['point_of_sale_id' => $pos->id, 'branch_id' => $branch->id, 'user_id' => $user->id, 'status' => 'open']);
        $form['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $product = Product::sole();
        $packs = $product->packs->keyBy('kind');
        $item = ['product_id' => $product->id, 'presentation_id' => $packs['box']->presentation_id, 'package_quantity' => 1, 'unit_price' => 10];
        $purchase = ['warehouse_id' => $warehouse->id, 'purchase_date' => today()->toDateString(), 'items' => [$item]];
        $this->postJson(route('purchases.store'), $purchase)->assertJsonValidationErrors('items.0.batch_number');
        $purchase['items'][0] += ['batch_number' => 'L01', 'expires_on' => today()->addYear()->toDateString()];
        $this->post(route('purchases.store'), $purchase)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_details', ['batch_number' => 'L01', 'quantity' => 100]);
        $user->givePermissionTo(Permission::findOrCreate('inventory.view'));
        $this->get(route('products.variants', $product))->assertOk()->assertSee('100 und');
        $status = route('products.variants.status', [$product, $product->variants()->sole()]);
        $this->patch($status, ['active' => 0])->assertRedirect();
        $this->postJson(route('purchases.store'), $purchase)->assertUnprocessable();
        $this->assertSame(100, (int) InventoryStock::sum('quantity'));
        $this->patch($status, ['active' => 1])->assertRedirect();
        $this->post(route('inventory.defragment.store'), $item + ['warehouse_id' => $warehouse->id, 'destination' => 'blister'])->assertSessionHasNoErrors();
        $item['presentation_id'] = $packs['blister']->presentation_id;
        $this->assertDatabaseHas('inventory_movements', ['presentation_id' => $item['presentation_id'], 'package_quantity' => 10]);
        $this->postJsonAsCashier(route('pos.sales.store'), ['items' => [$item]])->assertJsonValidationErrors('items.0.product_id');
        $form['variant'] += ['dispensing' => 'Con receta', 'components' => [
            ['ingredient' => 'A', 'concentration_id' => Concentration::whereCompanyId($company)->firstOrFail()->id]],
            'pharmaceutical_form_id' => PharmaceuticalForm::whereCompanyId($company)->firstOrFail()->id];
        $this->put(route('products.update', $product), $form)->assertSessionHasNoErrors();
        $altered = $form;
        $altered['variant']['components'][0]['ingredient'] = 'Otro';
        $this->put(route('products.update', $product), $altered)->assertSessionHasErrors('variant');
        $this->assertSame('A', $product->variants()->sole()->components()->sole()->ingredient);
        $this->get(route('pos.index'))->assertOk()->assertSee($product->name);
        $this->postAsCashier(route('pos.sales.store'), ['items' => [$item]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sale_details', ['presentation_id' => $item['presentation_id'], 'quantity' => 10]);
    }

    public function test_barcodes_are_private_to_the_company_and_master_data_is_reusable(): void
    {
        $form = $this->setupForm();
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $second = $this->setupForm();
        $this->getJson(route('products.lookup', ['code' => '000123']))->assertExactJson([]);
        $this->post(route('products.store'), $second)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('products', 2);
        $master = Product::factory()->create(['company_id' => null, 'name' => 'Referencia global', 'active' => true,
            'category_id' => Category::factory()->create(['company_id' => null])->id, 'product_type_id' => null]);
        app(VariantService::class)->save($master, ['barcode' => 'GLOBAL-01', 'price' => 25]);
        $this->getJson(route('products.lookup', ['code' => 'GLOBAL-01']))->assertOk()
            ->assertJsonPath('name', 'Referencia global')->assertJsonMissingPath('price');
    }

    public function test_standard_commercial_modal_creates_variant_and_limits_purchase_units(): void
    {
        $data = $this->setupForm();
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        $headers = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->get(route('products.variants', $product))->assertOk()->assertSee('commercial_modal=1');
        $this->get(route('products.edit', [$product, 'new_variant' => 1, 'commercial_modal' => 1]), $headers)
            ->assertOk()->assertSee('Nombre comercial')->assertSee('Unidad de compra')->assertSee('Controlar lotes');
        $unit = MeasurementUnit::whereCompanyId($product->company_id)->whereAbbreviation('und')->sole();
        $other = MeasurementUnit::whereCompanyId($product->company_id)->whereNotIn('abbreviation', ['und', 'cj'])->firstOrFail();
        $payload = ['standard_commercial' => 1, 'manage' => 1, 'name' => $product->name,
            'category_id' => $product->category_id, 'product_type_id' => $product->product_type_id,
            'variant' => ['new' => 1, 'name' => 'Comercial', 'barcode' => 'NUEVO-123', 'purchase_id' => $other->id,
                'base_id' => $unit->id, 'price' => 12, 'batch' => 1, 'expiration' => 1]];
        $this->putJson(route('products.update', $product), $payload, $headers)->assertUnprocessable()->assertJsonValidationErrors('variant.purchase_id');
        $payload['variant']['purchase_id'] = $unit->id;
        $this->putJson(route('products.update', $product), $payload, $headers)->assertOk()->assertJsonPath('success', true);
        $variant = $product->variants()->whereName('Comercial')->sole();
        $this->assertTrue((bool) $variant->batch);
        $this->assertTrue((bool) $variant->expiration);
        $this->assertSame('NUEVO-123', $variant->packs()->whereKind('base')->sole()->codes()->sole()->code);
    }

    public function test_new_product_can_save_independent_commercial_variant_settings(): void
    {
        $data = $this->setupForm();
        $this->get(route('products.create'))->assertOk()->assertSee('data-extra-dialog', false)
            ->assertSee('Nueva variante comercial')->assertSee('Unidad base de inventario');
        $unit = MeasurementUnit::whereCompanyId(auth()->user()->company_id)->whereAbbreviation('und')->sole();
        $box = MeasurementUnit::whereCompanyId(auth()->user()->company_id)->whereAbbreviation('cj')->sole();
        $data['extras'] = [['name' => 'Fresa', 'barcode' => 'STRAWBERRY', 'price' => 8,
            'purchase_id' => $box->id, 'base_id' => $unit->id, 'purchase_factor' => 12,
            'batch' => 1, 'expiration' => 1]];
        $this->postJson(route('products.store'), $data, ['X-Requested-With' => 'XMLHttpRequest'])->assertCreated();
        $variant = Product::sole()->variants()->whereName('Fresa')->sole();
        $this->assertFalse((bool) $variant->fractional);
        $this->assertTrue((bool) $variant->batch);
        $this->assertTrue((bool) $variant->expiration);
        $this->assertEquals(12, $variant->packs()->whereKind('purchase')->sole()->units_per_package);
        $this->assertEquals(8, $variant->packs()->whereKind('base')->sole()->sale_price);
    }

    public function test_first_commercial_variant_replaces_unconfigured_default(): void
    {
        $data = $this->setupForm();
        $unit = MeasurementUnit::whereCompanyId(auth()->user()->company_id)->whereAbbreviation('und')->sole();
        $data['primary_configured'] = 0;
        $data['extras'] = [['name' => 'Única', 'barcode' => 'UNICA-01', 'price' => 9,
            'purchase_id' => $unit->id, 'base_id' => $unit->id]];
        $this->postJson(route('products.store'), $data, ['X-Requested-With' => 'XMLHttpRequest'])->assertCreated();
        $variant = Product::sole()->variants()->sole();
        $this->assertSame('Única', $variant->name);
        $this->assertTrue((bool) $variant->is_default);
        $this->assertSame('UNICA-01', $variant->packs()->whereKind('base')->sole()->codes()->sole()->code);
    }

    public function test_inventory_from_new_product_uses_selected_commercial_variant(): void
    {
        $data = $this->setupForm();
        $unit = MeasurementUnit::whereCompanyId(auth()->user()->company_id)->whereAbbreviation('und')->sole();
        $data['primary_configured'] = 0;
        $data['extras'] = [
            ['name' => 'Primera', 'price' => 2, 'purchase_id' => $unit->id, 'base_id' => $unit->id],
            ['name' => 'Segunda', 'price' => 3, 'purchase_id' => $unit->id, 'base_id' => $unit->id],
        ];
        $data['income'] = 1;
        $data['income_extra_index'] = 1;
        $response = $this->postJson(route('products.store'), $data, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $product = Product::sole();
        $chosen = $product->variants()->whereName('Segunda')->sole();
        $presentation = $chosen->packs()->where('is_default_purchase', true)->sole();
        $response->assertJsonPath('redirect_url', route('purchases.create', ['product_id' => $product->id, 'presentation_id' => $presentation->presentation_id]))
            ->assertJsonPath('return_url', route('products.edit', $product));
    }

    public function test_new_commercial_variant_supports_fractional_box_sales(): void
    {
        $data = $this->setupForm();
        $unit = MeasurementUnit::whereCompanyId(auth()->user()->company_id)->whereAbbreviation('und')->sole();
        $box = MeasurementUnit::whereCompanyId(auth()->user()->company_id)->whereAbbreviation('cj')->sole();
        $data['extras'] = [['name' => 'Caja comercial', 'purchase_id' => $box->id, 'base_id' => $unit->id,
            'fractional' => 1, 'box' => 12, 'price' => 2, 'box_price' => 20]];
        $this->postJson(route('products.store'), $data, ['X-Requested-With' => 'XMLHttpRequest'])->assertCreated();
        $variant = Product::sole()->variants()->whereName('Caja comercial')->sole();
        $this->assertTrue((bool) $variant->fractional);
        $this->assertEquals(12, $variant->packs()->whereKind('box')->sole()->units_per_package);
        $this->assertEquals(20, $variant->packs()->whereKind('box')->sole()->sale_price);
    }

    public function test_standard_product_editor_lists_variants_and_general_update_preserves_them(): void
    {
        $data = $this->setupForm();
        $data['extras'] = [['name' => 'Fresa', 'barcode' => 'EDIT-FRESA', 'price' => 5]];
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        $variant = $product->variants()->whereName('Fresa')->sole();
        $this->get(route('products.edit', $product))->assertOk()
            ->assertSee('data-standard-product-editor="1"', false)->assertSee('data-standard-variant-list', false)
            ->assertSee('Fresa')->assertSee('Nueva variante comercial')->assertSee('commercial_modal=1');
        $medicine = ProductType::whereCompanyId($product->company_id)->whereCode('MEDICINE')->sole();
        $html = $this->get(route('products.edit', $product))->assertOk()->getContent();
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//select[@id="product_type_id"]/option[@value="'.$medicine->id.'"]')->length);
        $this->putJson(route('products.update', $product), [
            'name' => 'Producto editado', 'category_id' => $data['category_id'], 'product_type_id' => $data['product_type_id'],
        ], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame('Fresa', $variant->refresh()->name);
        $this->assertSame('EDIT-FRESA', $variant->packs()->whereKind('base')->sole()->codes()->sole()->code);
    }

    public function test_manage_variants_and_preserve_disabled_status(): void
    {
        $data = $this->setupForm();
        $this->get(route('products.create'))->assertOk()->assertSee('Variantes comerciales');
        $data['extras'] = [['name' => 'Limón', 'price' => '3', 'barcode' => 'ABC'], ['name' => 'Menta']];
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        $this->assertCount(3, $product->variants);
        $lemon = $product->variants->firstWhere('name', 'Limón');
        $this->assertEquals(300, $lemon->packs->firstWhere('kind', 'box')->sale_price);
        $this->assertEquals(3, $product->variants->pluck('sku')->unique()->count());
        $this->assertDatabaseCount('inventory_movements', 0);
        $url = route('products.variants', $product);
        $this->get($url)->assertOk()->assertSee('Limón')->assertSee('ABC')->assertSee('Mayorista')
            ->assertDontSee('Existencias totales');
        auth()->user()->givePermissionTo(Permission::findOrCreate('inventory.view'));
        $this->get($url)->assertOk()->assertSee('Existencias totales');
        $this->get(route('products.edit', [$product, 'duplicate' => $lemon->id]))
            ->assertOk()->assertSee('Limón (copia)')->assertDontSee('value="ABC"', false)
            ->assertSee('name="variant[new]" value="1"', false)->assertSee('name="variant[id]" value=""', false);
        $status = route('products.variants.status', [$product, $lemon]);
        $this->patch($status, ['active' => 0])->assertRedirect();
        $this->assertSame(2, $product->variants()->sellable()->count());
        $this->assertFalse($lemon->packs()->where('is_active', true)->exists());
        $this->put(route('products.update', $product), [
            'name' => $product->name, 'category_id' => $product->category_id,
            'variant' => ['id' => $lemon->id, 'name' => 'Lima', 'price' => 5, 'base_id' => $data['variant']['base_id']],
        ])->assertSessionHasNoErrors();
        $this->assertFalse($lemon->packs()->where('is_active', true)->exists());
        $this->patch($status, ['active' => 1])->assertRedirect();
        $this->assertSame(3, $product->variants()->sellable()->count());
        $this->put(route('products.update', $product), [
            'name' => $product->name, 'category_id' => $product->category_id, 'manage' => 1,
            'variant' => ['new' => 1, 'name' => 'Lima (copia)', 'price' => 5, 'base_id' => $data['variant']['base_id']],
        ])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertSame(4, $product->variants()->count());
        $this->assertSame('ABC', $lemon->refresh()->packs->firstWhere('kind', 'base')->codes()->sole()->code);
        $this->patch(route('products.variants.status', [$product, 999999]), ['active' => 0])->assertNotFound();
        auth()->user()->revokePermissionTo('products.update');
        $this->patch($status, ['active' => 0])->assertForbidden();
        $this->get($url)->assertOk()->assertDontSee('Duplicar');
    }

    public function test_medicine_dispensing_is_shared_and_readiness_is_recalculated(): void
    {
        $data = $this->setupForm();
        $company = auth()->user()->company_id;
        $data['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $forms = PharmaceuticalForm::whereCompanyId($company)->take(2)->get();
        $data['variant'] += ['dispensing' => 'Venta libre', 'pharmaceutical_form_id' => $forms[0]->id,
            'components' => [['ingredient' => 'Zinc', 'concentration_id' => Concentration::whereCompanyId($company)->firstOrFail()->id]]];
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        $first = $product->variants()->sole();
        $secondData = $data;
        $secondData['variant']['new'] = 1;
        $secondData['variant']['pharmaceutical_form_id'] = $forms[1]->id;
        unset($secondData['variant']['dispensing'], $secondData['variant']['barcode'], $secondData['variant']['codes']);
        $this->put(route('products.update', $product), $secondData)->assertSessionHasNoErrors();
        $second = $product->variants()->whereKeyNot($first->id)->sole();
        $this->assertSame('Venta libre', $second->dispensing);
        $this->assertTrue((bool) $second->ready);
        $data['variant']['id'] = $first->id;
        $data['variant']['dispensing'] = 'Con receta';
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame('Con receta', $second->refresh()->dispensing);
        $this->assertTrue((bool) $second->ready);
        $data['variant']['dispensing'] = null;
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertNull($second->refresh()->dispensing);
        $this->assertFalse((bool) $second->ready);
    }

    public function test_medicine_management_starts_with_medicine_and_opens_the_requested_stage(): void
    {
        $data = $this->setupForm();
        $company = auth()->user()->company_id;
        $data['product_type_id'] = ProductType::whereCompanyId($company)->whereCode('MEDICINE')->sole()->id;
        $data['variant'] += ['dispensing' => 'Venta libre', 'components' => [[
            'ingredient' => 'Zinc', 'concentration_id' => Concentration::whereCompanyId($company)->firstOrFail()->id,
        ]], 'pharmaceutical_form_id' => PharmaceuticalForm::whereCompanyId($company)->firstOrFail()->id];
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        $variant = $product->variants()->sole();
        $this->assertSame($variant->form->name.' '.$variant->components->sole()->concentration->name, $variant->name);
        $editForm = route('products.edit', [$product, 'manage' => 1, 'variant' => $variant->id, 'step' => 2]);
        $editPacks = route('products.edit', [$product, 'manage' => 1, 'variant' => $variant->id, 'step' => 3]);
        $this->get(route('products.variants', $product))->assertOk()
            ->assertSeeInOrder(['Principios activos:', 'Zinc', 'Formas y concentraciones', 'Ver presentaciones'])
            ->assertSee($editForm)->assertSee($editPacks)->assertSee('<details', false);
        $this->get($editPacks)->assertOk()->assertSee('data-wizard-initial="3"', false);
        $this->get(route('products.edit', [$product, 'step' => 4]))->assertOk()->assertSee('data-wizard-initial="4"', false);
        $this->get(route('products.show', $product))->assertRedirect(route('products.edit', ['product' => $product, 'step' => 1]));
        $wizard = $this->get(route('products.edit', [$product, 'step' => 1]))->assertOk();
        $wizard->assertSee('Registro de medicamento')->assertSee('data-wizard-progress', false)
            ->assertDontSee('Ahora estás en')->assertSee('data-wizard-button="3"', false)->assertSee('data-wizard-button="4"', false)
            ->assertSee('data-medicine data-wizard-stage="1" hidden><span class="form-label">Condición de dispensación', false);
        $actions = $this->getJson(route('datatables.products'))->assertOk()->json('data.0.actions');
        $this->assertStringContainsString(route('products.edit', [$product, 'step' => 1]), $actions);
        $this->assertStringContainsString('>Ver</a>', $actions);
        auth()->user()->revokePermissionTo('products.update');
        $readOnlyActions = $this->getJson(route('datatables.products'))->assertOk()->json('data.0.actions');
        $this->assertStringNotContainsString(route('products.show', $product), $readOnlyActions);
        $this->assertStringNotContainsString('>Ver</a>', $readOnlyActions);
        $this->get(route('products.show', $product))->assertOk()->assertSee($product->name);
        auth()->user()->givePermissionTo(Permission::findOrCreate('products.update'));
        $newUrl = route('products.edit', [$product, 'manage' => 1, 'new_variant' => 1, 'step' => 2]);
        $this->get($editForm)->assertOk()->assertSee($newUrl)->assertSee('+ Nueva forma y concentración')
            ->assertSee('data-form-dialog', false)->assertSee('data-edit-current', false)
            ->assertSee('data-open-form href="'.e($newUrl).'"', false)->assertSee('Guardar y continuar')
            ->assertDontSee('Renombrar en catálogo')->assertDontSee('+ Crear forma');
        foreach (['pharmaceutical-forms.create', 'pharmaceutical-forms.update'] as $permission) {
            auth()->user()->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->get($newUrl)->assertDontSee('+ Crear forma')->assertDontSee('Renombrar en catálogo')
            ->assertSee('name="variant[pharmaceutical_form_id]"', false)
            ->assertSee('Configurar manualmente')->assertSee('id="formulation-choice"', false)
            ->assertDontSee('Usar formulación existente')->assertDontSee('Opciones LINAME')->assertSee('data-switch-variant data-form-edit', false)
            ->assertSee('>Editar</a>', false)->assertDontSee('+ Nueva forma y concentración')
            ->assertOk()->assertSee('data-wizard-initial="2"', false)->assertSee('value="Zinc" selected', false)
            ->assertSee('name="variant[new]" value="1"', false);
        $this->put(route('products.update', $product), $data + ['manage' => 1, 'continue_step' => 3])
            ->assertSessionHasNoErrors()->assertRedirect(route('products.edit', ['product' => $product->id, 'variant' => $variant->id, 'step' => 3, 'manage' => 1]));
        $this->putJson(route('products.update', $product), $data + ['manage' => 1, 'continue_step' => 3], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('next_url', route('products.edit', ['product' => $product->id, 'variant' => $variant->id, 'step' => 3, 'manage' => 1]));
        $this->putJson(route('products.update', $product), $data + ['continue_step' => 4], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('next_url', route('products.edit', ['product' => $product->id, 'variant' => $variant->id, 'step' => 4]));
        $otherForm = PharmaceuticalForm::whereCompanyId($company)->where('id', '!=', $variant->pharmaceutical_form_id)->firstOrFail();
        $otherStrength = Concentration::whereCompanyId($company)->where('id', '!=', $data['variant']['components'][0]['concentration_id'])->firstOrFail();
        $data['variant'] = ['new' => 1, 'pharmaceutical_form_id' => $otherForm->id,
            'components' => [['ingredient' => 'Zinc', 'concentration_id' => $otherStrength->id]]];
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $otherVariant = $product->variants()->where('is_default', false)->sole();
        $this->assertSame($otherForm->name.' '.$otherStrength->name, $otherVariant->name);
        $otherUrl = route('products.edit', ['product' => $product->id, 'variant' => $otherVariant->id, 'step' => 2, 'manage' => 1]);
        $summary = $this->get(route('products.edit', [$product, 'step' => 4, 'manage' => 1]))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($summary->getContent());
        $this->assertStringNotContainsString('SKU', (new \DOMXPath($document))->evaluate('string(//*[@data-wizard-stage="4"][@aria-labelledby="medicine-summary-title"])'));
        $links = (new \DOMXPath($document))->query('//*[@data-summary-commercial]//a[normalize-space()="Configurar"]');
        $this->assertSame(1, $links->length);
        $this->assertSame(route('products.edit', ['product' => $product->id, 'variant' => $otherVariant->id, 'step' => 3, 'manage' => 1]), $links->item(0)->getAttribute('href'));
        $editLinks = (new \DOMXPath($document))->query('//*[@data-summary-commercial]//a[normalize-space()="Editar"]');
        $this->assertSame(1, $editLinks->length);
        $this->assertSame(route('products.edit', [$product, 'variant' => $variant->id, 'step' => 2, 'manage' => 1]), $editLinks->item(0)->getAttribute('href'));
        $this->assertNotNull($otherVariant->medicine_formulation_id);
        $this->get($otherUrl)->assertOk()->assertSee('data-wizard-initial="2"', false)
            ->assertSee('name="variant[id]" value="'.$otherVariant->id.'"', false)
            ->assertSee('name="variant[medicine_formulation_id]" value="'.$otherVariant->medicine_formulation_id.'"', false);
        $this->get($editForm)->assertOk()->assertSee('Formas y concentraciones registradas')
            ->assertSee($otherForm->name)->assertSee($otherStrength->name)->assertSee($otherUrl)->assertSee('Actual')
            ->assertSee('data-open-form href="'.e($otherUrl).'"', false)
            ->assertSee('data-form-select href="'.e($otherUrl).'"', false);
        $this->get($otherUrl)->assertOk()->assertDontSee('data-form-select href="'.e($otherUrl).'"', false)
            ->assertSee('data-form-select href="'.e(route('products.edit', [$product, 'variant' => $variant->id, 'step' => 2, 'manage' => 1])).'"', false);

        $duplicate = $data;
        $duplicate['variant']['components'][0]['ingredient'] = ' ZINC ';
        $duplicate['variant']['pharmaceutical_form_id'] = (string) $otherForm->id;
        $duplicate['variant']['components'][0]['concentration_id'] = (string) $otherStrength->id;
        $this->putJson(route('products.update', $product), $duplicate + ['continue_step' => 3], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertUnprocessable()->assertJsonValidationErrors('variant')->assertSee('registrada para el medicamento');
        $duplicate['variant'] = ['new' => 1, 'medicine_formulation_id' => $otherVariant->medicine_formulation_id];
        $this->putJson(route('products.update', $product), $duplicate + ['commercial_editor' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('variant');
        $this->assertSame(2, $product->variants()->count());

        $data['variant']['new'] = 0;
        $data['variant']['id'] = $otherVariant->id;
        $strength = $variant->components->sole()->concentration;
        $data['variant']['components'][] = ['ingredient' => 'Calcio', 'concentration_id' => $strength->id];
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame($otherForm->name.' '.$otherStrength->name.' + '.$strength->name, $otherVariant->refresh()->name);

    }

    public function test_duplicate_extra_barcode_rolls_back_entire_registration(): void
    {
        $data = $this->setupForm();
        $data['extras'] = [['name' => 'Otro', 'barcode' => $data['variant']['barcode']]];
        $this->post(route('products.store'), $data)->assertSessionHasErrors('variant');
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_variants', 0);
    }

    public function test_pos_shows_medicine_commercial_names_and_laboratories_without_repeating_form(): void
    {
        $form = $this->setupForm();
        $user = auth()->user();
        $company = $user->company;
        $branch = Branch::factory()->for($company)->create();
        $warehouse = Warehouse::factory()->for($branch)->create();
        $pos = PointOfSale::factory()->for($branch)->create(['warehouse_id' => $warehouse->id]);
        $pos->users()->sync([$user->id]);
        CashRegister::factory()->create(['point_of_sale_id' => $pos->id, 'branch_id' => $branch->id, 'user_id' => $user->id, 'status' => 'open']);
        $supplier = Supplier::factory()->for($company)->create();
        Country::initialize();
        $labs = collect(['SAE', 'Bagó'])->map(fn ($name) => Manufacturer::create(['company_id' => $company->id,
            'name' => $name, 'active' => true, 'country_id' => Country::whereCode('BO')->sole()->id]));
        $form['product_type_id'] = ProductType::whereCompanyId($company->id)->whereCode('MEDICINE')->sole()->id;
        $form['name'] = 'Marca SAE';
        $form['manufacturer_id'] = $labs[0]->id;
        $form['commercial_editor'] = 1;
        $form['variant'] += ['dispensing' => 'Venta libre', 'pharmaceutical_form_id' => PharmaceuticalForm::whereCompanyId($company->id)->firstOrFail()->id,
            'components' => [['ingredient' => 'Paracetamol', 'concentration_id' => Concentration::whereCompanyId($company->id)->firstOrFail()->id]]];
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $product = Product::sole();
        $first = $product->variants()->sole();
        $form['name'] = 'Marca Bagó';
        $form['manufacturer_id'] = $labs[1]->id;
        $form['commercial_formulation'] = $first->medicine_formulation_id;
        $form['variant']['new'] = 1;
        $form['variant']['medicine_formulation_id'] = $first->medicine_formulation_id;
        $form['variant']['barcode'] = 'BAGO-NEW';
        unset($form['variant']['codes']);
        $this->put(route('products.update', $product), $form)->assertSessionHasNoErrors();
        $second = $product->variants()->whereKeyNot($first->id)->sole();
        foreach ([$first, $second] as $variant) {
            $this->post(route('purchases.store'), ['warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id,
                'purchase_date' => today()->toDateString(), 'items' => [['product_id' => $product->id,
                    'presentation_id' => $variant->packs()->where('is_default_purchase', true)->sole()->presentation_id,
                    'package_quantity' => 1, 'unit_price' => 2, 'batch_number' => 'LOTE-1', 'expires_on' => today()->addYear()->toDateString()]],
            ])->assertSessionHasNoErrors();
        }
        $options = collect($this->get(route('pos.index'))->assertOk()->viewData('stockAvailability')[$product->id]['presentations'])->keyBy('id');
        foreach ([[$first, 'Marca SAE', 'SAE'], [$second, 'Marca Bagó', 'Bagó']] as [$variant, $name, $lab]) {
            $base = $variant->packs()->whereKind('base')->sole();
            $this->assertSame($name.' · '.$lab.' · '.$first->name, $options[$base->presentation_id]['variantName']);
        }
        $this->assertSame($first->name.' (2)', $second->fresh()->name);
        $second->update(['name' => 'Presentación especial (2)']);
        $options = collect($this->get(route('pos.index'))->assertOk()->viewData('stockAvailability')[$product->id]['presentations'])->keyBy('id');
        $base = $second->packs()->whereKind('base')->sole();
        $this->assertSame('Marca Bagó · Bagó · Presentación especial (2)', $options[$base->presentation_id]['variantName']);
    }

    public function test_pos_sells_variants_created_by_new_product_wizard_from_their_own_level(): void
    {
        $form = $this->setupForm();
        $user = auth()->user();
        $company = $user->company;
        $branch = Branch::factory()->for($company)->create();
        $warehouse = Warehouse::factory()->for($branch)->create();
        $rack = $warehouse->locations()->create(['name' => 'Estante', 'levels' => 2]);
        $pos = PointOfSale::factory()->for($branch)->create(['warehouse_id' => $warehouse->id]);
        $pos->users()->sync([$user->id]);
        CashRegister::factory()->create(['point_of_sale_id' => $pos->id, 'branch_id' => $branch->id, 'user_id' => $user->id, 'status' => 'open']);
        $supplier = Supplier::factory()->for($company)->create();
        $unit = MeasurementUnit::whereCompanyId($company->id)->whereAbbreviation('und')->sole();
        $box = MeasurementUnit::whereCompanyId($company->id)->whereAbbreviation('cj')->sole();
        $form['primary_configured'] = 0;
        $form['extras'] = [
            ['name' => 'Roja', 'barcode' => 'ROJA-1', 'price' => 5, 'base_id' => $unit->id, 'purchase_id' => $box->id, 'fractional' => 1, 'box' => 10],
            ['name' => 'Azul', 'barcode' => 'AZUL-1', 'price' => 8, 'base_id' => $unit->id, 'purchase_id' => $unit->id],
        ];
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $product = Product::sole();
        $red = $product->variants()->whereName('Roja')->sole();
        $blue = $product->variants()->whereName('Azul')->sole();
        foreach ([[$red, 1, 1], [$blue, 2, 4]] as [$variant, $level, $quantity]) {
            $this->post(route('purchases.store'), ['warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id, 'purchase_date' => today()->toDateString(),
                'items' => [['product_id' => $product->id, 'presentation_id' => $variant->packs()->where('is_default_purchase', true)->sole()->presentation_id,
                    'package_quantity' => $quantity, 'unit_price' => 2, 'warehouse_location_id' => $rack->id, 'location_level' => $level]],
            ])->assertSessionHasNoErrors();
        }
        $options = collect($this->get(route('pos.index'))->assertOk()->viewData('stockAvailability')[$product->id]['presentations'])->keyBy('id');
        $redBase = $red->packs()->whereKind('base')->sole();
        $blueBase = $blue->packs()->whereKind('base')->sole();
        $this->assertEquals(5, $options[$redBase->presentation_id]['price']);
        $this->assertEquals(8, $options[$blueBase->presentation_id]['price']);
        $this->assertSame('Estante · Nivel 1', $options[$redBase->presentation_id]['lots'][0]['location']);
        $this->assertSame('Estante · Nivel 2', $options[$blueBase->presentation_id]['lots'][0]['location']);
        $this->postAsCashier(route('pos.sales.store'), ['items' => [
            ['product_id' => $product->id, 'presentation_id' => $redBase->presentation_id, 'package_quantity' => 2, 'unit_price' => 5],
            ['product_id' => $product->id, 'presentation_id' => $blueBase->presentation_id, 'package_quantity' => 1, 'unit_price' => 8],
        ]])->assertSessionHasNoErrors();
        $this->assertEquals(8, InventoryStock::whereProductVariantId($red->id)->sum('quantity'));
        $this->assertEquals(3, InventoryStock::whereProductVariantId($blue->id)->sum('quantity'));
        $this->assertEquals(18, Sale::sole()->total);
    }

    public function test_pos_selects_variant_and_keeps_two_sources_of_the_same_lot_separate(): void
    {
        $form = $this->setupForm();
        $user = auth()->user();
        $company = $user->company;
        $branch = Branch::factory()->for($company)->create();
        $warehouse = Warehouse::factory()->for($branch)->create();
        $pos = PointOfSale::factory()->for($branch)->create(['warehouse_id' => $warehouse->id]);
        $pos->users()->sync([$user->id]);
        CashRegister::factory()->create(['point_of_sale_id' => $pos->id, 'branch_id' => $branch->id, 'user_id' => $user->id, 'status' => 'open']);
        $supplier = Supplier::factory()->for($company)->create(['name' => 'Central']);
        Country::initialize();
        $lab = Manufacturer::create(['company_id' => $company->id, 'name' => 'Lab Norte', 'active' => true,
            'country_id' => Country::whereCode('BO')->sole()->id]);
        $form['manufacturer_id'] = $lab->id;
        $form['variant'] += ['name' => 'Limón', 'batch' => 1, 'expiration' => 1, 'sku' => 'LIM-500'];
        $form['extras'] = [['name' => 'Fresa', 'barcode' => '000456', 'price' => '3.50']];
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $product = Product::sole();
        $lemon = $product->variants->firstWhere('name', 'Limón');
        $berry = $product->variants->firstWhere('name', 'Fresa');
        foreach ([[$lemon, 'supplier_id', $supplier->id], [$lemon, 'manufacturer_id', $lab->id], [$berry, 'supplier_id', $supplier->id]] as [$variant, $field, $source]) {
            $this->post(route('purchases.store'), [
                'warehouse_id' => $warehouse->id, 'purchase_date' => today()->toDateString(), $field => $source,
                'items' => [['product_id' => $product->id, 'presentation_id' => $variant->packs->firstWhere('kind', 'box')->presentation_id,
                    'package_quantity' => 1, 'unit_price' => 50, 'batch_number' => 'A1', 'expires_on' => today()->addYear()->toDateString()]],
            ])->assertSessionHasNoErrors();
        }
        $response = $this->get(route('pos.index'))->assertOk()->assertSee('pos-variant-picker');
        $options = collect($response->viewData('stockAvailability')[$product->id]['presentations'])->keyBy('id');
        $base = $lemon->packs->firstWhere('kind', 'base')->presentation_id;
        $this->assertSame('LIM-500', $options[$base]['sku']);
        $this->assertSame(['000123'], $options[$base]['codes']);
        $this->assertSame(2, $options->pluck('variant')->unique()->count());
        $lots = collect($options[$base]['lots'])->keyBy('origin');
        $this->assertEquals(100, $lots['Distribuidor · Central']['available']);
        $this->assertEquals(100, $lots['Laboratorio · Lab Norte']['available']);
        $this->postAsCashier(route('pos.sales.store'), ['items' => [[
            'product_id' => $product->id, 'presentation_id' => $base, 'package_quantity' => 3,
            'unit_price' => 2.5, 'stock_id' => $lots['Laboratorio · Lab Norte']['id'],
        ]]])->assertSessionHasNoErrors();
        $sale = Sale::sole();
        $this->assertSame($lab->id, $sale->allocations()->sole()->source_manufacturer_id);
        $this->assertEquals(97, InventoryStock::whereSourceManufacturerId($lab->id)->sum('quantity'));
        $this->assertEquals(200, InventoryStock::whereSourceSupplierId($supplier->id)->sum('quantity'));
        app(SaleService::class)->void($sale, 'Prueba', $user->id);
        $this->assertEquals(100, InventoryStock::whereSourceManufacturerId($lab->id)->sum('quantity'));
    }
}

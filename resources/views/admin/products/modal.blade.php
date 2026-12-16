<div id="productModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="productModalTitle">

    <div class="modal-box">

        <div class="modal-header">

            <h2 id="productModalTitle">Yeni məhsul</h2>

            <button type="button" class="modal-close" onclick="closeProductModal()" aria-label="Bağla">
                <i class="ti ti-x"></i>
            </button>

        </div>

        <form id="productForm"
            action="{{ route('admin.products.store') }}"
            data-store-url="{{ route('admin.products.store') }}"
            method="POST"
            enctype="multipart/form-data">

            @csrf

            <input type="hidden" id="product_id" name="product_id">

            <div class="modal-content">

                <div class="form-group">
                    <label for="pm-name">Məhsul adı</label>
                    <input id="pm-name" type="text" class="settings-input" name="name" maxlength="150" required>
                </div>

                <div class="form-group">
                    <label for="pm-category">Kateqoriya</label>
                    <select id="pm-category" class="settings-input" name="category_id" required>
                        @forelse ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @empty
                            <option value="">Əvvəlcə kateqoriya yaradın</option>
                        @endforelse
                    </select>
                </div>

                <div class="grid2">
                    <div class="form-group">
                        <label for="pm-price">Qiymət, ₼</label>
                        <input id="pm-price" type="number" step="0.01" min="0" name="price" class="settings-input" required>
                    </div>
                    <div class="form-group">
                        <label for="pm-old-price">Köhnə qiymət, ₼ <span class="form-optional">— endirim üçün</span></label>
                        <input id="pm-old-price" type="number" step="0.01" min="0" name="old_price" class="settings-input">
                    </div>
                </div>

                <div class="grid2">
                    <div class="form-group">
                        <label for="pm-stock">Stok, ədəd</label>
                        <input id="pm-stock" type="number" min="0" name="stock" class="settings-input" required>
                    </div>
                    <div class="form-group">
                        <label for="pm-badge">Etiket <span class="form-optional">— məs. «Yeni»</span></label>
                        <input id="pm-badge" type="text" name="badge" maxlength="30" class="settings-input">
                    </div>
                </div>

                <div class="form-group">
                    <label for="pm-description">Təsvir</label>
                    <textarea id="pm-description" name="description" rows="5" maxlength="5000" class="settings-input"></textarea>
                </div>

                <div class="form-group">
                    <label for="productImage">Şəkil <span class="form-optional">— JPG, PNG və ya WEBP, 10 MB-a qədər</span></label>
                    <input id="productImage" type="file" name="image" accept="image/jpeg,image/png,image/webp">
                </div>

                <img id="imagePreview" class="image-preview" alt="" style="display:none">

                <div class="form-checks">
                    <label>
                        <input type="checkbox" name="featured" value="1">
                        Seçilmiş — ana səhifədə göstər
                    </label>
                    <label>
                        <input type="checkbox" checked name="is_active" value="1">
                        Satışda — saytda görünür
                    </label>
                </div>

            </div>

            <div class="modal-footer">
                <button type="button" class="tb-btn" onclick="closeProductModal()">Ləğv et</button>
                <button class="tb-btn tb-btn-p" type="submit">Yadda saxla</button>
            </div>

        </form>

    </div>

</div>

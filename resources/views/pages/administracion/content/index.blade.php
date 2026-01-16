@if (session('warning'))
     <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_acccount_deactivated">
      <div class="kt-modal-content max-w-[500px] w-full">
       <div class="kt-modal-header justify-end border-0 pt-5">
        <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline" data-kt-modal-dismiss="true">
         <i class="ki-filled ki-cross">
         </i>
        </button>
       </div>
       <div class="kt-modal-body flex flex-col items-center pt-0 pb-10">
        <div class="mb-9">
         <img alt="image" class="dark:hidden max-h-[150px]" src="{{ asset('assets/media/illustrations/23.svg') }}">
          <img alt="image" class="light:hidden max-h-[150px]" src="{{ asset('assets/media/illustrations/23-dark.svg') }}">
          </img>
         </img>
        </div>
        <h3 class="text-lg font-medium text-mono text-center mb-3">
         Se ha cerrado su otra sesión
        </h3>
        <div class="text-sm text-center text-secondary-foreground mb-7">
         {{ session('warning') }}
         <br/>
        </div>
        <button class="kt-btn kt-btn-primary flex justify-center" data-kt-modal-dismiss="true">
         Ok
        </button>
       </div>
      </div>
     </div>
     <script>
      window.onload = () => {
		const modalEl = KTDom.getElement('#modal_acccount_deactivated');
		const modal = KTModal.getInstance(modalEl);
		modal?.show();
	};
     </script>
@endif
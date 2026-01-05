     <!-- Container -->
     <div class="kt-container-fixed" id="contentContainer">
     </div>
     <!-- End of Container -->
     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-xl font-medium leading-none text-mono">
         Mini Cards
        </h1>
        <div class="flex items-center gap-2 text-sm font-normal text-secondary-foreground">
         Central Hub for Personal Customization
        </div>
       </div>
       <div class="flex items-center gap-2.5">
        <a class="kt-btn kt-btn-outline" href="#">
         Upload CSV
        </a>
        <a class="kt-btn kt-btn-primary" href="#">
         Add User
        </a>
       </div>
      </div>
     </div>
     <!-- End of Container -->
     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="flex flex-col items-stretch gap-5 lg:gap-7.5">
       <div class="flex flex-wrap items-center gap-5 justify-between">
        <h3 class="text-base text-mono font-medium">
         Showing 4 Users
        </h3>
        <div class="flex items-center flex-wrap gap-5">
         <div class="flex items-center gap-2.5">
          <select class="kt-select w-36" data-kt-select="true" data-kt-select-placeholder="Select a status">
           <option value="1">
            Active
           </option>
           <option value="2">
            Disabled
           </option>
           <option value="2">
            Pending
           </option>
          </select>
          <select class="kt-select w-36" data-kt-select="true" data-kt-select-placeholder="Select a sort">
           <option value="1">
            Latest
           </option>
           <option value="2">
            Older
           </option>
           <option value="3">
            Oldest
           </option>
          </select>
          <button class="kt-btn kt-btn-outline kt-btn-primary">
           <i class="ki-filled ki-setting-4">
           </i>
           Filters
          </button>
         </div>
         <div class="flex">
          <label class="kt-input">
           <i class="ki-filled ki-magnifier">
           </i>
           <input placeholder="Type name, team" type="text" value=""/>
          </label>
         </div>
         <div class="kt-toggle-group kt-toggle-group-sm" data-kt-tabs="true">
          <a class="kt-btn kt-btn-icon active" data-kt-tab-toggle="#author_cards" href="#">
           <i class="ki-filled ki-category">
           </i>
          </a>
          <a class="kt-btn kt-btn-icon" data-kt-tab-toggle="#author_list" href="#">
           <i class="ki-filled ki-row-horizontal">
           </i>
          </a>
         </div>
        </div>
       </div>
       <div class="flex flex-col gap-5 lg:gap-7.5" id="author_cards">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-7.5">
         <div class="kt-card">
          <div class="kt-card-header p-0 bg-no-repeat bg-cover bg-center kt-card-rounded-t h-40" style="background-image: url('assets/media/images/2600x1200/bg-7.png')">
          </div>
          <div class="kt-card-content mb-7.5 p-0">
           <div class="flex transform -translate-y-1/2 px-5 lg:px-7.5 gap-1.5">
            <div class="size-[120px] in-[.authors-row]:size-[80px] shrink-0 relative">
             <img class="rounded-full" src="assets/media/avatars/300-1.png"/>
             <div class="flex size-3 bg-green-500 rounded-full ring-2 ring-background absolute bottom-2 start-[93px] in-[.authors-row]:start-[64px]">
             </div>
            </div>
            <div class="flex flex-col justify-end grow">
             <div class="flex items-center justify-between flex-wrap gap-2">
              <div class="flex flex-col justify-end gap-0.5">
               <div class="flex items-center gap-1.5">
                <a class="hover:text-primary text-base leading-5 font-medium text-mono" href="#">
                 Jenny Klabber
                </a>
                <svg class="text-primary" fill="none" height="16" viewbox="0 0 15 16" width="15" xmlns="http://www.w3.org/2000/svg">
                 <path d="M14.5425 6.89749L13.5 5.83999C13.4273 5.76877 13.3699 5.6835 13.3312 5.58937C13.2925 5.49525 13.2734 5.39424 13.275 5.29249V3.79249C13.274 3.58699 13.2324 3.38371 13.1527 3.19432C13.0729 3.00494 12.9565 2.83318 12.8101 2.68892C12.6638 2.54466 12.4904 2.43073 12.2998 2.35369C12.1093 2.27665 11.9055 2.23801 11.7 2.23999H10.2C10.0982 2.24159 9.99722 2.22247 9.9031 2.18378C9.80898 2.1451 9.72371 2.08767 9.65249 2.01499L8.60249 0.957487C8.30998 0.665289 7.91344 0.50116 7.49999 0.50116C7.08654 0.50116 6.68999 0.665289 6.39749 0.957487L5.33999 1.99999C5.26876 2.07267 5.1835 2.1301 5.08937 2.16879C4.99525 2.20747 4.89424 2.22659 4.79249 2.22499H3.29249C3.08699 2.22597 2.88371 2.26754 2.69432 2.34731C2.50494 2.42709 2.33318 2.54349 2.18892 2.68985C2.04466 2.8362 1.93073 3.00961 1.85369 3.20013C1.77665 3.39064 1.73801 3.5945 1.73999 3.79999V5.29999C1.74159 5.40174 1.72247 5.50275 1.68378 5.59687C1.6451 5.691 1.58767 5.77627 1.51499 5.84749L0.457487 6.89749C0.165289 7.19 0.00115967 7.58654 0.00115967 7.99999C0.00115967 8.41344 0.165289 8.80998 0.457487 9.10249L1.49999 10.16C1.57267 10.2312 1.6301 10.3165 1.66878 10.4106C1.70747 10.5047 1.72659 10.6057 1.72499 10.7075V12.2075C1.72597 12.413 1.76754 12.6163 1.84731 12.8056C1.92709 12.995 2.04349 13.1668 2.18985 13.3111C2.3362 13.4553 2.50961 13.5692 2.70013 13.6463C2.89064 13.7233 3.0945 13.762 3.29999 13.76H4.79999C4.90174 13.7584 5.00275 13.7775 5.09687 13.8162C5.191 13.8549 5.27627 13.9123 5.34749 13.985L6.40499 15.0425C6.69749 15.3347 7.09404 15.4988 7.50749 15.4988C7.92094 15.4988 8.31748 15.3347 8.60999 15.0425L9.65999 14C9.73121 13.9273 9.81647 13.8699 9.9106 13.8312C10.0047 13.7925 10.1057 13.7734 10.2075 13.775H11.7075C12.1212 13.775 12.518 13.6106 12.8106 13.3181C13.1031 13.0255 13.2675 12.6287 13.2675 12.215V10.715C13.2659 10.6132 13.285 10.5122 13.3237 10.4181C13.3624 10.324 13.4198 10.2387 13.4925 10.1675L14.55 9.10999C14.6953 8.96452 14.8104 8.79176 14.8887 8.60164C14.9671 8.41152 15.007 8.20779 15.0063 8.00218C15.0056 7.79656 14.9643 7.59311 14.8847 7.40353C14.8051 7.21394 14.6888 7.04197 14.5425 6.89749ZM10.635 6.64999L6.95249 10.25C6.90055 10.3026 6.83864 10.3443 6.77038 10.3726C6.70212 10.4009 6.62889 10.4153 6.55499 10.415C6.48062 10.4139 6.40719 10.3982 6.33896 10.3685C6.27073 10.3389 6.20905 10.2961 6.15749 10.2425L4.37999 8.44249C4.32532 8.39044 4.28169 8.32793 4.25169 8.25867C4.22169 8.18941 4.20593 8.11482 4.20536 8.03934C4.20479 7.96387 4.21941 7.88905 4.24836 7.81934C4.27731 7.74964 4.31999 7.68647 4.37387 7.63361C4.42774 7.58074 4.4917 7.53926 4.56194 7.51163C4.63218 7.484 4.70726 7.47079 4.78271 7.47278C4.85816 7.47478 4.93244 7.49194 5.00112 7.52324C5.0698 7.55454 5.13148 7.59935 5.18249 7.65499L6.56249 9.05749L9.84749 5.84749C9.95296 5.74215 10.0959 5.68298 10.245 5.68298C10.394 5.68298 10.537 5.74215 10.6425 5.84749C10.6953 5.90034 10.737 5.96318 10.7653 6.03234C10.7935 6.1015 10.8077 6.1756 10.807 6.25031C10.8063 6.32502 10.7908 6.39884 10.7612 6.46746C10.7317 6.53608 10.6888 6.59813 10.635 6.64999Z" fill="currentColor">
                 </path>
                </svg>
               </div>
               <span class="text-secondary-foreground text-xs">
                Houston, Texas
               </span>
              </div>
              <button class="kt-btn kt-btn-outline">
               <i class="ki-filled ki-like-shapes">
               </i>
               Work with me
              </button>
             </div>
            </div>
           </div>
           <div class="flex gap-5 kt-scrollable-x -mt-8 ms-7.5">
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/6.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Geometric Patterns
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                81023
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/7.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Artistic Expressions
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                67890
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/24.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Duolingo Tech Hub
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                59374
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/27.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Duolingo Language
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                34214
               </span>
              </div>
             </div>
            </div>
           </div>
          </div>
          <div class="kt-card-footer justify-center">
           <a class="kt-link kt-link-underlined kt-link-dashed" href="html/demo1/account/members/team-members.html">
            View Profile
           </a>
          </div>
         </div>
         <div class="kt-card">
          <div class="kt-card-header p-0 bg-no-repeat bg-cover bg-center kt-card-rounded-t h-40" style="background-image: url('assets/media/images/2600x1200/bg-8.png')">
          </div>
          <div class="kt-card-content mb-7.5 p-0">
           <div class="flex transform -translate-y-1/2 px-5 lg:px-7.5 gap-1.5">
            <div class="size-[120px] in-[.authors-row]:size-[80px] shrink-0 relative">
             <img class="rounded-full" src="assets/media/avatars/300-3.png"/>
             <div class="flex size-3 bg-green-500 rounded-full ring-2 ring-background absolute bottom-2 start-[93px] in-[.authors-row]:start-[64px]">
             </div>
            </div>
            <div class="flex flex-col justify-end grow">
             <div class="flex items-center justify-between flex-wrap gap-2">
              <div class="flex flex-col justify-end gap-0.5">
               <div class="flex items-center gap-1.5">
                <a class="hover:text-primary text-base leading-5 font-medium text-mono" href="#">
                 Ralph Edwards
                </a>
                <svg class="text-primary" fill="none" height="16" viewbox="0 0 15 16" width="15" xmlns="http://www.w3.org/2000/svg">
                 <path d="M14.5425 6.89749L13.5 5.83999C13.4273 5.76877 13.3699 5.6835 13.3312 5.58937C13.2925 5.49525 13.2734 5.39424 13.275 5.29249V3.79249C13.274 3.58699 13.2324 3.38371 13.1527 3.19432C13.0729 3.00494 12.9565 2.83318 12.8101 2.68892C12.6638 2.54466 12.4904 2.43073 12.2998 2.35369C12.1093 2.27665 11.9055 2.23801 11.7 2.23999H10.2C10.0982 2.24159 9.99722 2.22247 9.9031 2.18378C9.80898 2.1451 9.72371 2.08767 9.65249 2.01499L8.60249 0.957487C8.30998 0.665289 7.91344 0.50116 7.49999 0.50116C7.08654 0.50116 6.68999 0.665289 6.39749 0.957487L5.33999 1.99999C5.26876 2.07267 5.1835 2.1301 5.08937 2.16879C4.99525 2.20747 4.89424 2.22659 4.79249 2.22499H3.29249C3.08699 2.22597 2.88371 2.26754 2.69432 2.34731C2.50494 2.42709 2.33318 2.54349 2.18892 2.68985C2.04466 2.8362 1.93073 3.00961 1.85369 3.20013C1.77665 3.39064 1.73801 3.5945 1.73999 3.79999V5.29999C1.74159 5.40174 1.72247 5.50275 1.68378 5.59687C1.6451 5.691 1.58767 5.77627 1.51499 5.84749L0.457487 6.89749C0.165289 7.19 0.00115967 7.58654 0.00115967 7.99999C0.00115967 8.41344 0.165289 8.80998 0.457487 9.10249L1.49999 10.16C1.57267 10.2312 1.6301 10.3165 1.66878 10.4106C1.70747 10.5047 1.72659 10.6057 1.72499 10.7075V12.2075C1.72597 12.413 1.76754 12.6163 1.84731 12.8056C1.92709 12.995 2.04349 13.1668 2.18985 13.3111C2.3362 13.4553 2.50961 13.5692 2.70013 13.6463C2.89064 13.7233 3.0945 13.762 3.29999 13.76H4.79999C4.90174 13.7584 5.00275 13.7775 5.09687 13.8162C5.191 13.8549 5.27627 13.9123 5.34749 13.985L6.40499 15.0425C6.69749 15.3347 7.09404 15.4988 7.50749 15.4988C7.92094 15.4988 8.31748 15.3347 8.60999 15.0425L9.65999 14C9.73121 13.9273 9.81647 13.8699 9.9106 13.8312C10.0047 13.7925 10.1057 13.7734 10.2075 13.775H11.7075C12.1212 13.775 12.518 13.6106 12.8106 13.3181C13.1031 13.0255 13.2675 12.6287 13.2675 12.215V10.715C13.2659 10.6132 13.285 10.5122 13.3237 10.4181C13.3624 10.324 13.4198 10.2387 13.4925 10.1675L14.55 9.10999C14.6953 8.96452 14.8104 8.79176 14.8887 8.60164C14.9671 8.41152 15.007 8.20779 15.0063 8.00218C15.0056 7.79656 14.9643 7.59311 14.8847 7.40353C14.8051 7.21394 14.6888 7.04197 14.5425 6.89749ZM10.635 6.64999L6.95249 10.25C6.90055 10.3026 6.83864 10.3443 6.77038 10.3726C6.70212 10.4009 6.62889 10.4153 6.55499 10.415C6.48062 10.4139 6.40719 10.3982 6.33896 10.3685C6.27073 10.3389 6.20905 10.2961 6.15749 10.2425L4.37999 8.44249C4.32532 8.39044 4.28169 8.32793 4.25169 8.25867C4.22169 8.18941 4.20593 8.11482 4.20536 8.03934C4.20479 7.96387 4.21941 7.88905 4.24836 7.81934C4.27731 7.74964 4.31999 7.68647 4.37387 7.63361C4.42774 7.58074 4.4917 7.53926 4.56194 7.51163C4.63218 7.484 4.70726 7.47079 4.78271 7.47278C4.85816 7.47478 4.93244 7.49194 5.00112 7.52324C5.0698 7.55454 5.13148 7.59935 5.18249 7.65499L6.56249 9.05749L9.84749 5.84749C9.95296 5.74215 10.0959 5.68298 10.245 5.68298C10.394 5.68298 10.537 5.74215 10.6425 5.84749C10.6953 5.90034 10.737 5.96318 10.7653 6.03234C10.7935 6.1015 10.8077 6.1756 10.807 6.25031C10.8063 6.32502 10.7908 6.39884 10.7612 6.46746C10.7317 6.53608 10.6888 6.59813 10.635 6.64999Z" fill="currentColor">
                 </path>
                </svg>
               </div>
               <span class="text-secondary-foreground text-xs">
                Sacramento, California
               </span>
              </div>
              <button class="kt-btn kt-btn-outline">
               <i class="ki-filled ki-like-shapes">
               </i>
               Work with me
              </button>
             </div>
            </div>
           </div>
           <div class="flex gap-5 kt-scrollable-x -mt-8 ms-7.5">
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/1.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Geometric Patterns
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                98472
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/25.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Artistic Expressions
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                20194
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/3.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Geometric Patterns
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                37649
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/5.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Geometric Patterns
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                47264
               </span>
              </div>
             </div>
            </div>
           </div>
          </div>
          <div class="kt-card-footer justify-center">
           <a class="kt-link kt-link-underlined kt-link-dashed" href="html/demo1/account/members/team-members.html">
            View Profile
           </a>
          </div>
         </div>
         <div class="kt-card">
          <div class="kt-card-header p-0 bg-no-repeat bg-cover bg-center kt-card-rounded-t h-40" style="background-image: url('assets/media/images/2600x1200/bg-9.png')">
          </div>
          <div class="kt-card-content mb-7.5 p-0">
           <div class="flex transform -translate-y-1/2 px-5 lg:px-7.5 gap-1.5">
            <div class="size-[120px] in-[.authors-row]:size-[80px] shrink-0 relative">
             <img class="rounded-full" src="assets/media/avatars/300-17.png"/>
             <div class="flex size-3 bg-violet-500 rounded-full ring-2 ring-background absolute bottom-2 start-[93px] in-[.authors-row]:start-[64px]">
             </div>
            </div>
            <div class="flex flex-col justify-end grow">
             <div class="flex items-center justify-between flex-wrap gap-2">
              <div class="flex flex-col justify-end gap-0.5">
               <div class="flex items-center gap-1.5">
                <a class="hover:text-primary text-base leading-5 font-medium text-mono" href="#">
                 Jacob Jones
                </a>
                <svg class="text-primary" fill="none" height="16" viewbox="0 0 15 16" width="15" xmlns="http://www.w3.org/2000/svg">
                 <path d="M14.5425 6.89749L13.5 5.83999C13.4273 5.76877 13.3699 5.6835 13.3312 5.58937C13.2925 5.49525 13.2734 5.39424 13.275 5.29249V3.79249C13.274 3.58699 13.2324 3.38371 13.1527 3.19432C13.0729 3.00494 12.9565 2.83318 12.8101 2.68892C12.6638 2.54466 12.4904 2.43073 12.2998 2.35369C12.1093 2.27665 11.9055 2.23801 11.7 2.23999H10.2C10.0982 2.24159 9.99722 2.22247 9.9031 2.18378C9.80898 2.1451 9.72371 2.08767 9.65249 2.01499L8.60249 0.957487C8.30998 0.665289 7.91344 0.50116 7.49999 0.50116C7.08654 0.50116 6.68999 0.665289 6.39749 0.957487L5.33999 1.99999C5.26876 2.07267 5.1835 2.1301 5.08937 2.16879C4.99525 2.20747 4.89424 2.22659 4.79249 2.22499H3.29249C3.08699 2.22597 2.88371 2.26754 2.69432 2.34731C2.50494 2.42709 2.33318 2.54349 2.18892 2.68985C2.04466 2.8362 1.93073 3.00961 1.85369 3.20013C1.77665 3.39064 1.73801 3.5945 1.73999 3.79999V5.29999C1.74159 5.40174 1.72247 5.50275 1.68378 5.59687C1.6451 5.691 1.58767 5.77627 1.51499 5.84749L0.457487 6.89749C0.165289 7.19 0.00115967 7.58654 0.00115967 7.99999C0.00115967 8.41344 0.165289 8.80998 0.457487 9.10249L1.49999 10.16C1.57267 10.2312 1.6301 10.3165 1.66878 10.4106C1.70747 10.5047 1.72659 10.6057 1.72499 10.7075V12.2075C1.72597 12.413 1.76754 12.6163 1.84731 12.8056C1.92709 12.995 2.04349 13.1668 2.18985 13.3111C2.3362 13.4553 2.50961 13.5692 2.70013 13.6463C2.89064 13.7233 3.0945 13.762 3.29999 13.76H4.79999C4.90174 13.7584 5.00275 13.7775 5.09687 13.8162C5.191 13.8549 5.27627 13.9123 5.34749 13.985L6.40499 15.0425C6.69749 15.3347 7.09404 15.4988 7.50749 15.4988C7.92094 15.4988 8.31748 15.3347 8.60999 15.0425L9.65999 14C9.73121 13.9273 9.81647 13.8699 9.9106 13.8312C10.0047 13.7925 10.1057 13.7734 10.2075 13.775H11.7075C12.1212 13.775 12.518 13.6106 12.8106 13.3181C13.1031 13.0255 13.2675 12.6287 13.2675 12.215V10.715C13.2659 10.6132 13.285 10.5122 13.3237 10.4181C13.3624 10.324 13.4198 10.2387 13.4925 10.1675L14.55 9.10999C14.6953 8.96452 14.8104 8.79176 14.8887 8.60164C14.9671 8.41152 15.007 8.20779 15.0063 8.00218C15.0056 7.79656 14.9643 7.59311 14.8847 7.40353C14.8051 7.21394 14.6888 7.04197 14.5425 6.89749ZM10.635 6.64999L6.95249 10.25C6.90055 10.3026 6.83864 10.3443 6.77038 10.3726C6.70212 10.4009 6.62889 10.4153 6.55499 10.415C6.48062 10.4139 6.40719 10.3982 6.33896 10.3685C6.27073 10.3389 6.20905 10.2961 6.15749 10.2425L4.37999 8.44249C4.32532 8.39044 4.28169 8.32793 4.25169 8.25867C4.22169 8.18941 4.20593 8.11482 4.20536 8.03934C4.20479 7.96387 4.21941 7.88905 4.24836 7.81934C4.27731 7.74964 4.31999 7.68647 4.37387 7.63361C4.42774 7.58074 4.4917 7.53926 4.56194 7.51163C4.63218 7.484 4.70726 7.47079 4.78271 7.47278C4.85816 7.47478 4.93244 7.49194 5.00112 7.52324C5.0698 7.55454 5.13148 7.59935 5.18249 7.65499L6.56249 9.05749L9.84749 5.84749C9.95296 5.74215 10.0959 5.68298 10.245 5.68298C10.394 5.68298 10.537 5.74215 10.6425 5.84749C10.6953 5.90034 10.737 5.96318 10.7653 6.03234C10.7935 6.1015 10.8077 6.1756 10.807 6.25031C10.8063 6.32502 10.7908 6.39884 10.7612 6.46746C10.7317 6.53608 10.6888 6.59813 10.635 6.64999Z" fill="currentColor">
                 </path>
                </svg>
               </div>
               <span class="text-secondary-foreground text-xs">
                Boston, Massachusetts
               </span>
              </div>
              <button class="kt-btn kt-btn-outline">
               <i class="ki-filled ki-like-shapes">
               </i>
               Work with me
              </button>
             </div>
            </div>
           </div>
           <div class="flex gap-5 kt-scrollable-x -mt-8 ms-7.5">
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/27.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Geometric Patterns
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                20495
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/28.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Artistic Expressions
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                73651
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/29.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Geometric Patterns
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                19482
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/5.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Geometric Patterns
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                39184
               </span>
              </div>
             </div>
            </div>
           </div>
          </div>
          <div class="kt-card-footer justify-center">
           <a class="kt-link kt-link-underlined kt-link-dashed" href="html/demo1/account/members/team-members.html">
            View Profile
           </a>
          </div>
         </div>
         <div class="kt-card">
          <div class="kt-card-header p-0 bg-no-repeat bg-cover bg-center kt-card-rounded-t h-40" style="background-image: url('assets/media/images/2600x1200/bg-10.png')">
          </div>
          <div class="kt-card-content mb-7.5 p-0">
           <div class="flex transform -translate-y-1/2 px-5 lg:px-7.5 gap-1.5">
            <div class="size-[120px] in-[.authors-row]:size-[80px] shrink-0 relative">
             <img class="rounded-full" src="assets/media/avatars/300-5.png"/>
             <div class="flex size-3 bg-violet-500 rounded-full ring-2 ring-background absolute bottom-2 start-[93px] in-[.authors-row]:start-[64px]">
             </div>
            </div>
            <div class="flex flex-col justify-end grow">
             <div class="flex items-center justify-between flex-wrap gap-2">
              <div class="flex flex-col justify-end gap-0.5">
               <div class="flex items-center gap-1.5">
                <a class="hover:text-primary text-base leading-5 font-medium text-mono" href="#">
                 Kristin Watson
                </a>
                <svg class="text-primary" fill="none" height="16" viewbox="0 0 15 16" width="15" xmlns="http://www.w3.org/2000/svg">
                 <path d="M14.5425 6.89749L13.5 5.83999C13.4273 5.76877 13.3699 5.6835 13.3312 5.58937C13.2925 5.49525 13.2734 5.39424 13.275 5.29249V3.79249C13.274 3.58699 13.2324 3.38371 13.1527 3.19432C13.0729 3.00494 12.9565 2.83318 12.8101 2.68892C12.6638 2.54466 12.4904 2.43073 12.2998 2.35369C12.1093 2.27665 11.9055 2.23801 11.7 2.23999H10.2C10.0982 2.24159 9.99722 2.22247 9.9031 2.18378C9.80898 2.1451 9.72371 2.08767 9.65249 2.01499L8.60249 0.957487C8.30998 0.665289 7.91344 0.50116 7.49999 0.50116C7.08654 0.50116 6.68999 0.665289 6.39749 0.957487L5.33999 1.99999C5.26876 2.07267 5.1835 2.1301 5.08937 2.16879C4.99525 2.20747 4.89424 2.22659 4.79249 2.22499H3.29249C3.08699 2.22597 2.88371 2.26754 2.69432 2.34731C2.50494 2.42709 2.33318 2.54349 2.18892 2.68985C2.04466 2.8362 1.93073 3.00961 1.85369 3.20013C1.77665 3.39064 1.73801 3.5945 1.73999 3.79999V5.29999C1.74159 5.40174 1.72247 5.50275 1.68378 5.59687C1.6451 5.691 1.58767 5.77627 1.51499 5.84749L0.457487 6.89749C0.165289 7.19 0.00115967 7.58654 0.00115967 7.99999C0.00115967 8.41344 0.165289 8.80998 0.457487 9.10249L1.49999 10.16C1.57267 10.2312 1.6301 10.3165 1.66878 10.4106C1.70747 10.5047 1.72659 10.6057 1.72499 10.7075V12.2075C1.72597 12.413 1.76754 12.6163 1.84731 12.8056C1.92709 12.995 2.04349 13.1668 2.18985 13.3111C2.3362 13.4553 2.50961 13.5692 2.70013 13.6463C2.89064 13.7233 3.0945 13.762 3.29999 13.76H4.79999C4.90174 13.7584 5.00275 13.7775 5.09687 13.8162C5.191 13.8549 5.27627 13.9123 5.34749 13.985L6.40499 15.0425C6.69749 15.3347 7.09404 15.4988 7.50749 15.4988C7.92094 15.4988 8.31748 15.3347 8.60999 15.0425L9.65999 14C9.73121 13.9273 9.81647 13.8699 9.9106 13.8312C10.0047 13.7925 10.1057 13.7734 10.2075 13.775H11.7075C12.1212 13.775 12.518 13.6106 12.8106 13.3181C13.1031 13.0255 13.2675 12.6287 13.2675 12.215V10.715C13.2659 10.6132 13.285 10.5122 13.3237 10.4181C13.3624 10.324 13.4198 10.2387 13.4925 10.1675L14.55 9.10999C14.6953 8.96452 14.8104 8.79176 14.8887 8.60164C14.9671 8.41152 15.007 8.20779 15.0063 8.00218C15.0056 7.79656 14.9643 7.59311 14.8847 7.40353C14.8051 7.21394 14.6888 7.04197 14.5425 6.89749ZM10.635 6.64999L6.95249 10.25C6.90055 10.3026 6.83864 10.3443 6.77038 10.3726C6.70212 10.4009 6.62889 10.4153 6.55499 10.415C6.48062 10.4139 6.40719 10.3982 6.33896 10.3685C6.27073 10.3389 6.20905 10.2961 6.15749 10.2425L4.37999 8.44249C4.32532 8.39044 4.28169 8.32793 4.25169 8.25867C4.22169 8.18941 4.20593 8.11482 4.20536 8.03934C4.20479 7.96387 4.21941 7.88905 4.24836 7.81934C4.27731 7.74964 4.31999 7.68647 4.37387 7.63361C4.42774 7.58074 4.4917 7.53926 4.56194 7.51163C4.63218 7.484 4.70726 7.47079 4.78271 7.47278C4.85816 7.47478 4.93244 7.49194 5.00112 7.52324C5.0698 7.55454 5.13148 7.59935 5.18249 7.65499L6.56249 9.05749L9.84749 5.84749C9.95296 5.74215 10.0959 5.68298 10.245 5.68298C10.394 5.68298 10.537 5.74215 10.6425 5.84749C10.6953 5.90034 10.737 5.96318 10.7653 6.03234C10.7935 6.1015 10.8077 6.1756 10.807 6.25031C10.8063 6.32502 10.7908 6.39884 10.7612 6.46746C10.7317 6.53608 10.6888 6.59813 10.635 6.64999Z" fill="currentColor">
                 </path>
                </svg>
               </div>
               <span class="text-secondary-foreground text-xs">
                Cleveland, Ohio
               </span>
              </div>
              <button class="kt-btn kt-btn-outline">
               <i class="ki-filled ki-like-shapes">
               </i>
               Work with me
              </button>
             </div>
            </div>
           </div>
           <div class="flex gap-5 kt-scrollable-x -mt-8 ms-7.5">
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/30.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Geometric Patterns
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                10382
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/31.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Artistic Expressions
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                49273
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/32.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Geometric Patterns
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                39104
               </span>
              </div>
             </div>
            </div>
            <div class="kt-card mb-4 border-0 last:me-5">
             <div class="bg-cover bg-no-repeat kt-card-rounded-t w-[240px] shrink-0 h-44" style="background-image: url('assets/media/images/600x600/5.jpg')">
             </div>
             <div class="kt-card-border kt-card-rounded-b px-3.5 pt-5 pb-2.5">
              <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
               Geometric Patterns
              </a>
              <div class="text-sm text-secondary-foreground">
               Token ID:
               <span class="text-sm font-medium text-foreground">
                49183
               </span>
              </div>
             </div>
            </div>
           </div>
          </div>
          <div class="kt-card-footer justify-center">
           <a class="kt-link kt-link-underlined kt-link-dashed" href="html/demo1/account/members/team-members.html">
            View Profile
           </a>
          </div>
         </div>
        </div>
        <div class="flex justify-center">
         <a class="kt-link kt-link-underlined kt-link-dashed" href="#">
          Show more Users
         </a>
        </div>
       </div>
       <div class="authors-row hidden" id="author_list">
        <div class="grid grid-cols-1 gap-5 lg:gap-7.5">
         <div class="kt-card">
          <div class="kt-card-content flex flex-wrap gap-5 items-center justify-between">
           <div class="flex items-center flex-wrap gap-3.5">
            <div class="size-[120px] in-[.authors-row]:size-[80px] shrink-0 relative">
             <img class="rounded-full" src="assets/media/avatars/300-1.png"/>
             <div class="flex size-3 bg-green-500 rounded-full ring-2 ring-background absolute bottom-2 start-[93px] in-[.authors-row]:start-[64px]">
             </div>
            </div>
            <div class="flex flex-col gap-1.5">
             <div class="flex items-center gap-1.5">
              <a class="hover:text-primary text-base leading-5 font-medium text-mono" href="#">
               Jenny Klabber
              </a>
              <svg class="text-primary" fill="none" height="16" viewbox="0 0 15 16" width="15" xmlns="http://www.w3.org/2000/svg">
               <path d="M14.5425 6.89749L13.5 5.83999C13.4273 5.76877 13.3699 5.6835 13.3312 5.58937C13.2925 5.49525 13.2734 5.39424 13.275 5.29249V3.79249C13.274 3.58699 13.2324 3.38371 13.1527 3.19432C13.0729 3.00494 12.9565 2.83318 12.8101 2.68892C12.6638 2.54466 12.4904 2.43073 12.2998 2.35369C12.1093 2.27665 11.9055 2.23801 11.7 2.23999H10.2C10.0982 2.24159 9.99722 2.22247 9.9031 2.18378C9.80898 2.1451 9.72371 2.08767 9.65249 2.01499L8.60249 0.957487C8.30998 0.665289 7.91344 0.50116 7.49999 0.50116C7.08654 0.50116 6.68999 0.665289 6.39749 0.957487L5.33999 1.99999C5.26876 2.07267 5.1835 2.1301 5.08937 2.16879C4.99525 2.20747 4.89424 2.22659 4.79249 2.22499H3.29249C3.08699 2.22597 2.88371 2.26754 2.69432 2.34731C2.50494 2.42709 2.33318 2.54349 2.18892 2.68985C2.04466 2.8362 1.93073 3.00961 1.85369 3.20013C1.77665 3.39064 1.73801 3.5945 1.73999 3.79999V5.29999C1.74159 5.40174 1.72247 5.50275 1.68378 5.59687C1.6451 5.691 1.58767 5.77627 1.51499 5.84749L0.457487 6.89749C0.165289 7.19 0.00115967 7.58654 0.00115967 7.99999C0.00115967 8.41344 0.165289 8.80998 0.457487 9.10249L1.49999 10.16C1.57267 10.2312 1.6301 10.3165 1.66878 10.4106C1.70747 10.5047 1.72659 10.6057 1.72499 10.7075V12.2075C1.72597 12.413 1.76754 12.6163 1.84731 12.8056C1.92709 12.995 2.04349 13.1668 2.18985 13.3111C2.3362 13.4553 2.50961 13.5692 2.70013 13.6463C2.89064 13.7233 3.0945 13.762 3.29999 13.76H4.79999C4.90174 13.7584 5.00275 13.7775 5.09687 13.8162C5.191 13.8549 5.27627 13.9123 5.34749 13.985L6.40499 15.0425C6.69749 15.3347 7.09404 15.4988 7.50749 15.4988C7.92094 15.4988 8.31748 15.3347 8.60999 15.0425L9.65999 14C9.73121 13.9273 9.81647 13.8699 9.9106 13.8312C10.0047 13.7925 10.1057 13.7734 10.2075 13.775H11.7075C12.1212 13.775 12.518 13.6106 12.8106 13.3181C13.1031 13.0255 13.2675 12.6287 13.2675 12.215V10.715C13.2659 10.6132 13.285 10.5122 13.3237 10.4181C13.3624 10.324 13.4198 10.2387 13.4925 10.1675L14.55 9.10999C14.6953 8.96452 14.8104 8.79176 14.8887 8.60164C14.9671 8.41152 15.007 8.20779 15.0063 8.00218C15.0056 7.79656 14.9643 7.59311 14.8847 7.40353C14.8051 7.21394 14.6888 7.04197 14.5425 6.89749ZM10.635 6.64999L6.95249 10.25C6.90055 10.3026 6.83864 10.3443 6.77038 10.3726C6.70212 10.4009 6.62889 10.4153 6.55499 10.415C6.48062 10.4139 6.40719 10.3982 6.33896 10.3685C6.27073 10.3389 6.20905 10.2961 6.15749 10.2425L4.37999 8.44249C4.32532 8.39044 4.28169 8.32793 4.25169 8.25867C4.22169 8.18941 4.20593 8.11482 4.20536 8.03934C4.20479 7.96387 4.21941 7.88905 4.24836 7.81934C4.27731 7.74964 4.31999 7.68647 4.37387 7.63361C4.42774 7.58074 4.4917 7.53926 4.56194 7.51163C4.63218 7.484 4.70726 7.47079 4.78271 7.47278C4.85816 7.47478 4.93244 7.49194 5.00112 7.52324C5.0698 7.55454 5.13148 7.59935 5.18249 7.65499L6.56249 9.05749L9.84749 5.84749C9.95296 5.74215 10.0959 5.68298 10.245 5.68298C10.394 5.68298 10.537 5.74215 10.6425 5.84749C10.6953 5.90034 10.737 5.96318 10.7653 6.03234C10.7935 6.1015 10.8077 6.1756 10.807 6.25031C10.8063 6.32502 10.7908 6.39884 10.7612 6.46746C10.7317 6.53608 10.6888 6.59813 10.635 6.64999Z" fill="currentColor">
               </path>
              </svg>
             </div>
             <span class="flex items-center text-secondary-foreground text-sm">
              <i class="ki-filled ki-geolocation me-1.5 text-mdtext-gray-500">
              </i>
              Houston, Texas
             </span>
            </div>
           </div>
           <div class="flex items-center flex-wrap gap-5 lg:gap-12">
            <div class="kt-card p-2.5">
             <div class="kt-scrollable-x">
              <div class="flex items-center gap-7.5 w-80 mb-2">
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/6.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Geometric Patterns
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   81023
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/7.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Artistic Expressions
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   67890
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/24.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Duolingo Tech Hub
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   59374
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/27.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Duolingo Language
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   34214
                  </span>
                 </div>
                </div>
               </div>
              </div>
             </div>
            </div>
            <a class="kt-link kt-link-underlined kt-link-dashed" href="#">
             View Profile
            </a>
            <button class="kt-btn kt-btn-outline">
             <i class="ki-filled ki-like-shapes">
             </i>
             Work with me
            </button>
           </div>
          </div>
         </div>
         <div class="kt-card">
          <div class="kt-card-content flex flex-wrap gap-5 items-center justify-between">
           <div class="flex items-center flex-wrap gap-3.5">
            <div class="size-[120px] in-[.authors-row]:size-[80px] shrink-0 relative">
             <img class="rounded-full" src="assets/media/avatars/300-3.png"/>
             <div class="flex size-3 bg-green-500 rounded-full ring-2 ring-background absolute bottom-2 start-[93px] in-[.authors-row]:start-[64px]">
             </div>
            </div>
            <div class="flex flex-col gap-1.5">
             <div class="flex items-center gap-1.5">
              <a class="hover:text-primary text-base leading-5 font-medium text-mono" href="#">
               Ralph Edwards
              </a>
              <svg class="text-primary" fill="none" height="16" viewbox="0 0 15 16" width="15" xmlns="http://www.w3.org/2000/svg">
               <path d="M14.5425 6.89749L13.5 5.83999C13.4273 5.76877 13.3699 5.6835 13.3312 5.58937C13.2925 5.49525 13.2734 5.39424 13.275 5.29249V3.79249C13.274 3.58699 13.2324 3.38371 13.1527 3.19432C13.0729 3.00494 12.9565 2.83318 12.8101 2.68892C12.6638 2.54466 12.4904 2.43073 12.2998 2.35369C12.1093 2.27665 11.9055 2.23801 11.7 2.23999H10.2C10.0982 2.24159 9.99722 2.22247 9.9031 2.18378C9.80898 2.1451 9.72371 2.08767 9.65249 2.01499L8.60249 0.957487C8.30998 0.665289 7.91344 0.50116 7.49999 0.50116C7.08654 0.50116 6.68999 0.665289 6.39749 0.957487L5.33999 1.99999C5.26876 2.07267 5.1835 2.1301 5.08937 2.16879C4.99525 2.20747 4.89424 2.22659 4.79249 2.22499H3.29249C3.08699 2.22597 2.88371 2.26754 2.69432 2.34731C2.50494 2.42709 2.33318 2.54349 2.18892 2.68985C2.04466 2.8362 1.93073 3.00961 1.85369 3.20013C1.77665 3.39064 1.73801 3.5945 1.73999 3.79999V5.29999C1.74159 5.40174 1.72247 5.50275 1.68378 5.59687C1.6451 5.691 1.58767 5.77627 1.51499 5.84749L0.457487 6.89749C0.165289 7.19 0.00115967 7.58654 0.00115967 7.99999C0.00115967 8.41344 0.165289 8.80998 0.457487 9.10249L1.49999 10.16C1.57267 10.2312 1.6301 10.3165 1.66878 10.4106C1.70747 10.5047 1.72659 10.6057 1.72499 10.7075V12.2075C1.72597 12.413 1.76754 12.6163 1.84731 12.8056C1.92709 12.995 2.04349 13.1668 2.18985 13.3111C2.3362 13.4553 2.50961 13.5692 2.70013 13.6463C2.89064 13.7233 3.0945 13.762 3.29999 13.76H4.79999C4.90174 13.7584 5.00275 13.7775 5.09687 13.8162C5.191 13.8549 5.27627 13.9123 5.34749 13.985L6.40499 15.0425C6.69749 15.3347 7.09404 15.4988 7.50749 15.4988C7.92094 15.4988 8.31748 15.3347 8.60999 15.0425L9.65999 14C9.73121 13.9273 9.81647 13.8699 9.9106 13.8312C10.0047 13.7925 10.1057 13.7734 10.2075 13.775H11.7075C12.1212 13.775 12.518 13.6106 12.8106 13.3181C13.1031 13.0255 13.2675 12.6287 13.2675 12.215V10.715C13.2659 10.6132 13.285 10.5122 13.3237 10.4181C13.3624 10.324 13.4198 10.2387 13.4925 10.1675L14.55 9.10999C14.6953 8.96452 14.8104 8.79176 14.8887 8.60164C14.9671 8.41152 15.007 8.20779 15.0063 8.00218C15.0056 7.79656 14.9643 7.59311 14.8847 7.40353C14.8051 7.21394 14.6888 7.04197 14.5425 6.89749ZM10.635 6.64999L6.95249 10.25C6.90055 10.3026 6.83864 10.3443 6.77038 10.3726C6.70212 10.4009 6.62889 10.4153 6.55499 10.415C6.48062 10.4139 6.40719 10.3982 6.33896 10.3685C6.27073 10.3389 6.20905 10.2961 6.15749 10.2425L4.37999 8.44249C4.32532 8.39044 4.28169 8.32793 4.25169 8.25867C4.22169 8.18941 4.20593 8.11482 4.20536 8.03934C4.20479 7.96387 4.21941 7.88905 4.24836 7.81934C4.27731 7.74964 4.31999 7.68647 4.37387 7.63361C4.42774 7.58074 4.4917 7.53926 4.56194 7.51163C4.63218 7.484 4.70726 7.47079 4.78271 7.47278C4.85816 7.47478 4.93244 7.49194 5.00112 7.52324C5.0698 7.55454 5.13148 7.59935 5.18249 7.65499L6.56249 9.05749L9.84749 5.84749C9.95296 5.74215 10.0959 5.68298 10.245 5.68298C10.394 5.68298 10.537 5.74215 10.6425 5.84749C10.6953 5.90034 10.737 5.96318 10.7653 6.03234C10.7935 6.1015 10.8077 6.1756 10.807 6.25031C10.8063 6.32502 10.7908 6.39884 10.7612 6.46746C10.7317 6.53608 10.6888 6.59813 10.635 6.64999Z" fill="currentColor">
               </path>
              </svg>
             </div>
             <span class="flex items-center text-secondary-foreground text-sm">
              <i class="ki-filled ki-geolocation me-1.5 text-mdtext-gray-500">
              </i>
              Sacramento, California
             </span>
            </div>
           </div>
           <div class="flex items-center flex-wrap gap-5 lg:gap-12">
            <div class="kt-card p-2.5">
             <div class="kt-scrollable-x">
              <div class="flex items-center gap-7.5 w-80 mb-2">
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/1.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Geometric Patterns
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   98472
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/25.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Artistic Expressions
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   20194
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/3.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Geometric Patterns
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   37649
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/5.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Geometric Patterns
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   47264
                  </span>
                 </div>
                </div>
               </div>
              </div>
             </div>
            </div>
            <a class="kt-link kt-link-underlined kt-link-dashed" href="">
             View Profile
            </a>
            <button class="kt-btn kt-btn-outline">
             <i class="ki-filled ki-like-shapes">
             </i>
             Work with me
            </button>
           </div>
          </div>
         </div>
         <div class="kt-card">
          <div class="kt-card-content flex flex-wrap gap-5 items-center justify-between">
           <div class="flex items-center flex-wrap gap-3.5">
            <div class="size-[120px] in-[.authors-row]:size-[80px] shrink-0 relative">
             <img class="rounded-full" src="assets/media/avatars/300-17.png"/>
             <div class="flex size-3 bg-violet-500 rounded-full ring-2 ring-background absolute bottom-2 start-[93px] in-[.authors-row]:start-[64px]">
             </div>
            </div>
            <div class="flex flex-col gap-1.5">
             <div class="flex items-center gap-1.5">
              <a class="hover:text-primary text-base leading-5 font-medium text-mono" href="#">
               Jacob Jones
              </a>
              <svg class="text-primary" fill="none" height="16" viewbox="0 0 15 16" width="15" xmlns="http://www.w3.org/2000/svg">
               <path d="M14.5425 6.89749L13.5 5.83999C13.4273 5.76877 13.3699 5.6835 13.3312 5.58937C13.2925 5.49525 13.2734 5.39424 13.275 5.29249V3.79249C13.274 3.58699 13.2324 3.38371 13.1527 3.19432C13.0729 3.00494 12.9565 2.83318 12.8101 2.68892C12.6638 2.54466 12.4904 2.43073 12.2998 2.35369C12.1093 2.27665 11.9055 2.23801 11.7 2.23999H10.2C10.0982 2.24159 9.99722 2.22247 9.9031 2.18378C9.80898 2.1451 9.72371 2.08767 9.65249 2.01499L8.60249 0.957487C8.30998 0.665289 7.91344 0.50116 7.49999 0.50116C7.08654 0.50116 6.68999 0.665289 6.39749 0.957487L5.33999 1.99999C5.26876 2.07267 5.1835 2.1301 5.08937 2.16879C4.99525 2.20747 4.89424 2.22659 4.79249 2.22499H3.29249C3.08699 2.22597 2.88371 2.26754 2.69432 2.34731C2.50494 2.42709 2.33318 2.54349 2.18892 2.68985C2.04466 2.8362 1.93073 3.00961 1.85369 3.20013C1.77665 3.39064 1.73801 3.5945 1.73999 3.79999V5.29999C1.74159 5.40174 1.72247 5.50275 1.68378 5.59687C1.6451 5.691 1.58767 5.77627 1.51499 5.84749L0.457487 6.89749C0.165289 7.19 0.00115967 7.58654 0.00115967 7.99999C0.00115967 8.41344 0.165289 8.80998 0.457487 9.10249L1.49999 10.16C1.57267 10.2312 1.6301 10.3165 1.66878 10.4106C1.70747 10.5047 1.72659 10.6057 1.72499 10.7075V12.2075C1.72597 12.413 1.76754 12.6163 1.84731 12.8056C1.92709 12.995 2.04349 13.1668 2.18985 13.3111C2.3362 13.4553 2.50961 13.5692 2.70013 13.6463C2.89064 13.7233 3.0945 13.762 3.29999 13.76H4.79999C4.90174 13.7584 5.00275 13.7775 5.09687 13.8162C5.191 13.8549 5.27627 13.9123 5.34749 13.985L6.40499 15.0425C6.69749 15.3347 7.09404 15.4988 7.50749 15.4988C7.92094 15.4988 8.31748 15.3347 8.60999 15.0425L9.65999 14C9.73121 13.9273 9.81647 13.8699 9.9106 13.8312C10.0047 13.7925 10.1057 13.7734 10.2075 13.775H11.7075C12.1212 13.775 12.518 13.6106 12.8106 13.3181C13.1031 13.0255 13.2675 12.6287 13.2675 12.215V10.715C13.2659 10.6132 13.285 10.5122 13.3237 10.4181C13.3624 10.324 13.4198 10.2387 13.4925 10.1675L14.55 9.10999C14.6953 8.96452 14.8104 8.79176 14.8887 8.60164C14.9671 8.41152 15.007 8.20779 15.0063 8.00218C15.0056 7.79656 14.9643 7.59311 14.8847 7.40353C14.8051 7.21394 14.6888 7.04197 14.5425 6.89749ZM10.635 6.64999L6.95249 10.25C6.90055 10.3026 6.83864 10.3443 6.77038 10.3726C6.70212 10.4009 6.62889 10.4153 6.55499 10.415C6.48062 10.4139 6.40719 10.3982 6.33896 10.3685C6.27073 10.3389 6.20905 10.2961 6.15749 10.2425L4.37999 8.44249C4.32532 8.39044 4.28169 8.32793 4.25169 8.25867C4.22169 8.18941 4.20593 8.11482 4.20536 8.03934C4.20479 7.96387 4.21941 7.88905 4.24836 7.81934C4.27731 7.74964 4.31999 7.68647 4.37387 7.63361C4.42774 7.58074 4.4917 7.53926 4.56194 7.51163C4.63218 7.484 4.70726 7.47079 4.78271 7.47278C4.85816 7.47478 4.93244 7.49194 5.00112 7.52324C5.0698 7.55454 5.13148 7.59935 5.18249 7.65499L6.56249 9.05749L9.84749 5.84749C9.95296 5.74215 10.0959 5.68298 10.245 5.68298C10.394 5.68298 10.537 5.74215 10.6425 5.84749C10.6953 5.90034 10.737 5.96318 10.7653 6.03234C10.7935 6.1015 10.8077 6.1756 10.807 6.25031C10.8063 6.32502 10.7908 6.39884 10.7612 6.46746C10.7317 6.53608 10.6888 6.59813 10.635 6.64999Z" fill="currentColor">
               </path>
              </svg>
             </div>
             <span class="flex items-center text-secondary-foreground text-sm">
              <i class="ki-filled ki-geolocation me-1.5 text-mdtext-gray-500">
              </i>
              Boston, Massachusetts
             </span>
            </div>
           </div>
           <div class="flex items-center flex-wrap gap-5 lg:gap-12">
            <div class="kt-card p-2.5">
             <div class="kt-scrollable-x">
              <div class="flex items-center gap-7.5 w-80 mb-2">
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/27.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Geometric Patterns
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   20495
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/28.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Artistic Expressions
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   73651
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/29.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Geometric Patterns
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   19482
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/5.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Geometric Patterns
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   39184
                  </span>
                 </div>
                </div>
               </div>
              </div>
             </div>
            </div>
            <a class="kt-link kt-link-underlined kt-link-dashed" href="">
             View Profile
            </a>
            <button class="kt-btn kt-btn-outline">
             <i class="ki-filled ki-like-shapes">
             </i>
             Work with me
            </button>
           </div>
          </div>
         </div>
         <div class="kt-card">
          <div class="kt-card-content flex flex-wrap gap-5 items-center justify-between">
           <div class="flex items-center flex-wrap gap-3.5">
            <div class="size-[120px] in-[.authors-row]:size-[80px] shrink-0 relative">
             <img class="rounded-full" src="assets/media/avatars/300-5.png"/>
             <div class="flex size-3 bg-violet-500 rounded-full ring-2 ring-background absolute bottom-2 start-[93px] in-[.authors-row]:start-[64px]">
             </div>
            </div>
            <div class="flex flex-col gap-1.5">
             <div class="flex items-center gap-1.5">
              <a class="hover:text-primary text-base leading-5 font-medium text-mono" href="#">
               Kristin Watson
              </a>
              <svg class="text-primary" fill="none" height="16" viewbox="0 0 15 16" width="15" xmlns="http://www.w3.org/2000/svg">
               <path d="M14.5425 6.89749L13.5 5.83999C13.4273 5.76877 13.3699 5.6835 13.3312 5.58937C13.2925 5.49525 13.2734 5.39424 13.275 5.29249V3.79249C13.274 3.58699 13.2324 3.38371 13.1527 3.19432C13.0729 3.00494 12.9565 2.83318 12.8101 2.68892C12.6638 2.54466 12.4904 2.43073 12.2998 2.35369C12.1093 2.27665 11.9055 2.23801 11.7 2.23999H10.2C10.0982 2.24159 9.99722 2.22247 9.9031 2.18378C9.80898 2.1451 9.72371 2.08767 9.65249 2.01499L8.60249 0.957487C8.30998 0.665289 7.91344 0.50116 7.49999 0.50116C7.08654 0.50116 6.68999 0.665289 6.39749 0.957487L5.33999 1.99999C5.26876 2.07267 5.1835 2.1301 5.08937 2.16879C4.99525 2.20747 4.89424 2.22659 4.79249 2.22499H3.29249C3.08699 2.22597 2.88371 2.26754 2.69432 2.34731C2.50494 2.42709 2.33318 2.54349 2.18892 2.68985C2.04466 2.8362 1.93073 3.00961 1.85369 3.20013C1.77665 3.39064 1.73801 3.5945 1.73999 3.79999V5.29999C1.74159 5.40174 1.72247 5.50275 1.68378 5.59687C1.6451 5.691 1.58767 5.77627 1.51499 5.84749L0.457487 6.89749C0.165289 7.19 0.00115967 7.58654 0.00115967 7.99999C0.00115967 8.41344 0.165289 8.80998 0.457487 9.10249L1.49999 10.16C1.57267 10.2312 1.6301 10.3165 1.66878 10.4106C1.70747 10.5047 1.72659 10.6057 1.72499 10.7075V12.2075C1.72597 12.413 1.76754 12.6163 1.84731 12.8056C1.92709 12.995 2.04349 13.1668 2.18985 13.3111C2.3362 13.4553 2.50961 13.5692 2.70013 13.6463C2.89064 13.7233 3.0945 13.762 3.29999 13.76H4.79999C4.90174 13.7584 5.00275 13.7775 5.09687 13.8162C5.191 13.8549 5.27627 13.9123 5.34749 13.985L6.40499 15.0425C6.69749 15.3347 7.09404 15.4988 7.50749 15.4988C7.92094 15.4988 8.31748 15.3347 8.60999 15.0425L9.65999 14C9.73121 13.9273 9.81647 13.8699 9.9106 13.8312C10.0047 13.7925 10.1057 13.7734 10.2075 13.775H11.7075C12.1212 13.775 12.518 13.6106 12.8106 13.3181C13.1031 13.0255 13.2675 12.6287 13.2675 12.215V10.715C13.2659 10.6132 13.285 10.5122 13.3237 10.4181C13.3624 10.324 13.4198 10.2387 13.4925 10.1675L14.55 9.10999C14.6953 8.96452 14.8104 8.79176 14.8887 8.60164C14.9671 8.41152 15.007 8.20779 15.0063 8.00218C15.0056 7.79656 14.9643 7.59311 14.8847 7.40353C14.8051 7.21394 14.6888 7.04197 14.5425 6.89749ZM10.635 6.64999L6.95249 10.25C6.90055 10.3026 6.83864 10.3443 6.77038 10.3726C6.70212 10.4009 6.62889 10.4153 6.55499 10.415C6.48062 10.4139 6.40719 10.3982 6.33896 10.3685C6.27073 10.3389 6.20905 10.2961 6.15749 10.2425L4.37999 8.44249C4.32532 8.39044 4.28169 8.32793 4.25169 8.25867C4.22169 8.18941 4.20593 8.11482 4.20536 8.03934C4.20479 7.96387 4.21941 7.88905 4.24836 7.81934C4.27731 7.74964 4.31999 7.68647 4.37387 7.63361C4.42774 7.58074 4.4917 7.53926 4.56194 7.51163C4.63218 7.484 4.70726 7.47079 4.78271 7.47278C4.85816 7.47478 4.93244 7.49194 5.00112 7.52324C5.0698 7.55454 5.13148 7.59935 5.18249 7.65499L6.56249 9.05749L9.84749 5.84749C9.95296 5.74215 10.0959 5.68298 10.245 5.68298C10.394 5.68298 10.537 5.74215 10.6425 5.84749C10.6953 5.90034 10.737 5.96318 10.7653 6.03234C10.7935 6.1015 10.8077 6.1756 10.807 6.25031C10.8063 6.32502 10.7908 6.39884 10.7612 6.46746C10.7317 6.53608 10.6888 6.59813 10.635 6.64999Z" fill="currentColor">
               </path>
              </svg>
             </div>
             <span class="flex items-center text-secondary-foreground text-sm">
              <i class="ki-filled ki-geolocation me-1.5 text-mdtext-gray-500">
              </i>
              Cleveland, Ohio
             </span>
            </div>
           </div>
           <div class="flex items-center flex-wrap gap-5 lg:gap-12">
            <div class="kt-card p-2.5">
             <div class="kt-scrollable-x">
              <div class="flex items-center gap-7.5 w-80 mb-2">
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/30.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Geometric Patterns
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   10382
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/31.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Artistic Expressions
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   49273
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/32.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Geometric Patterns
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   39104
                  </span>
                 </div>
                </div>
               </div>
               <div class="flex items-center gap-3.5 min-w-64 last:mr-5">
                <div class="rounded-md bg-no-repeat bg-cover min-w-24 max-w-24 h-12 shrink-0" style="background-image: url('assets/media/images/600x600/5.jpg')">
                </div>
                <div class="flex flex-col">
                 <a class="font-medium block text-mono hover:text-primary text-base leading-4 mb-2" href="#">
                  Geometric Patterns
                 </a>
                 <div class="text-sm text-secondary-foreground">
                  Token ID:
                  <span class="text-sm font-medium text-foreground">
                   49183
                  </span>
                 </div>
                </div>
               </div>
              </div>
             </div>
            </div>
            <a class="kt-link kt-link-underlined kt-link-dashed" href="">
             View Profile
            </a>
            <button class="kt-btn kt-btn-outline">
             <i class="ki-filled ki-like-shapes">
             </i>
             Work with me
            </button>
           </div>
          </div>
         </div>
        </div>
        <div class="flex grow justify-center pt-5 lg:pt-7.5">
         <a class="kt-link kt-link-underlined kt-link-dashed" href="#">
          Show more Users
         </a>
        </div>
       </div>
      </div>
     </div>
     <!-- End of Container -->
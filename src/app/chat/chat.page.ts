import { ChangeDetectorRef, Component, OnDestroy, OnInit, ViewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import {
  AlertController,
  IonButton,
  IonButtons,
  IonChip,
  IonContent,
  IonFooter,
  IonHeader,
  IonIcon,
  IonInput,
  IonSpinner,
  IonTitle,
  IonToolbar,
  ToastController,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import { cameraOutline, chevronBackOutline, imagesOutline, sendOutline } from 'ionicons/icons';

import {
  ChatMessage,
  ChatService,
  ChatStreamEvent,
  ConversationDetail,
  DealStatus,
  Offer,
} from '../services/chat.service';
import { AuthService } from '../services/auth.service';
import { Product } from '../services/product.service';
import { UserDataService } from '../services/user-data.service';

type TimelineItem =
  | { kind: 'message'; sortKey: string; message: ChatMessage }
  | { kind: 'offer'; sortKey: string; offer: Offer };

@Component({
  selector: 'app-chat',
  templateUrl: 'chat.page.html',
  styleUrls: ['chat.page.scss'],
  standalone: true,
  imports: [
    FormsModule,
    IonHeader,
    IonToolbar,
    IonButtons,
    IonTitle,
    IonContent,
    IonFooter,
    IonChip,
    IonInput,
    IonButton,
    IonIcon,
    IonSpinner,
  ],
})
export class ChatPage implements OnInit, OnDestroy {
  @ViewChild(IonContent) private content?: IonContent;

  private readonly buyerQuickReplies = ['還在嗎？', '可以便宜點嗎？', '在哪裡面交？'];
  private readonly sellerQuickReplies = ['還在的，有興趣嗎？', '這個價錢很實惠了', '可以約在港鐵站面交'];

  conversationId = 0;
  conversation?: ConversationDetail;
  product?: Product;
  messages: ChatMessage[] = [];
  offers: Offer[] = [];
  draft = '';
  isSending = false;
  isUploading = false;

  /**
   * SSE 在經過某些代理（例如 Cloudflare 隧道）時會被緩衝，訊息不會即時到達。
   * 所以同時用 2.5 秒輪詢做備援：SSE 正常時看不出差別，被緩衝時最多慢 2.5 秒。
   */
  private pollTimer?: ReturnType<typeof setInterval>;

  constructor(
    private route: ActivatedRoute,
    private router: Router,
    private chatService: ChatService,
    private alertController: AlertController,
    private toastController: ToastController,
    private cdr: ChangeDetectorRef,
    public auth: AuthService,
    public userData: UserDataService,
  ) {
    // 功能：聊天圖片上傳 — 相簿與拍照兩個入口共用 sendOutline 圖示集
    addIcons({ sendOutline, cameraOutline, imagesOutline, chevronBackOutline });
  }

  /** 這件商品是不是自己刊登的（決定角色：賣家 or 買家） */
  get isOwner(): boolean {
    if (this.conversation?.seller) {
      return this.conversation.seller === this.auth.username;
    }

    return this.userData.myListingIds.map(Number).includes(Number(this.product?.id ?? 0));
  }

  get dealStatus(): DealStatus {
    return this.conversation?.deal_status ?? 'negotiating';
  }

  get canConfirmDeal(): boolean {
    return !!this.conversation
      && this.conversation.buyer === this.auth.username
      && this.dealStatus === 'reserved';
  }

  get canCompleteDeal(): boolean {
    return this.isOwner && this.dealStatus === 'reserved';
  }

  get productStatusText(): string {
    if (this.dealStatus === 'completed') {
      return '交易已完成';
    }
    if (this.dealStatus === 'reserved') {
      return '已預留，等待面交';
    }

    return this.latestOffer ? this.dealStatusText(this.latestOffer) : '還沒有出價';
  }

  /** 依角色回傳固定陣列引用，避免 zoneless 下每次變更檢測都產生新陣列 */
  get quickReplies(): readonly string[] {
    return this.isOwner ? this.sellerQuickReplies : this.buyerQuickReplies;
  }

  /** 訊息與議價卡片按時間合併成同一條時間線 */
  get timeline(): TimelineItem[] {
    const items: TimelineItem[] = [
      ...this.messages.map((message) => ({
        kind: 'message' as const,
        sortKey: `${message.created_at}#${String(message.id).padStart(10, '0')}`,
        message,
      })),
      ...this.offers.map((offer) => ({
        kind: 'offer' as const,
        sortKey: `${offer.created_at}#o${String(offer.id).padStart(10, '0')}`,
        offer,
      })),
    ];

    return items.sort((a, b) => (a.sortKey < b.sortKey ? -1 : a.sortKey > b.sortKey ? 1 : 0));
  }

  canReplyTo(offer: Offer): boolean {
    return this.isOwner && offer.status === 'pending';
  }

  get latestOffer(): Offer | undefined {
    return this.offers.length > 0 ? this.offers[this.offers.length - 1] : undefined;
  }

  dealStatusText(offer: Offer): string {
    switch (offer.status) {
      case 'pending':
        return '等待回覆';
      case 'accepted':
        return '已預留，等待面交';
      default:
        return '已拒絕，可再出價';
    }
  }

  async confirmMeetup(event: Event) {
    event.stopPropagation();

    try {
      await this.chatService.confirmDeal(this.conversationId);
      await this.showToast('已確認約定，已通知賣家');
    } catch (error) {
      await this.showToast(error instanceof Error ? error.message : '確認失敗');
    } finally {
      this.cdr.markForCheck();
    }
  }

  async completeDeal(event: Event) {
    event.stopPropagation();

    try {
      await this.chatService.completeDeal(this.conversationId);

      if (this.conversation) {
        this.conversation = { ...this.conversation, deal_status: 'completed' };
      }
      if (this.product) {
        this.product = { ...this.product, status: 'sold' };
      }

      await this.showToast('交易已完成');
    } catch (error) {
      await this.showToast(error instanceof Error ? error.message : '完成交易失敗');
    } finally {
      this.cdr.markForCheck();
    }
  }

  offerBubbleTitle(offer: Offer): string {
    const mine = offer.buyer === this.auth.username;

    switch (offer.status) {
      case 'pending':
        return mine ? '我已出價，待回覆' : '買家已出價，待回覆';
      case 'accepted':
        return '出價已同意';
      default:
        return '出價已婉拒';
    }
  }

  offerNote(offer: Offer): string {
    switch (offer.status) {
      case 'pending':
        return '請雙方溝通及時確認價格';
      case 'accepted':
        return '商品已預留，請約定面交時間與地點';
      default:
        return '買家可以再提出新價格';
    }
  }

  async replyToOffer(offer: Offer, action: 'accept' | 'reject') {
    try {
      const status = await this.chatService.replyOffer(offer.id, action);

      this.offers = this.offers.map((item) =>
        item.id === offer.id ? { ...item, status } : item,
      );

      if (status === 'accepted') {
        const detail = await this.chatService.detail(this.conversationId);
        this.conversation = detail.conversation;
        this.product = this.toProduct(detail.conversation);
        this.offers = detail.offers;
      }

      await this.showToast(status === 'accepted' ? '已同意出價' : '已拒絕出價');
    } catch (error) {
      await this.showToast(error instanceof Error ? error.message : '回覆失敗');
    } finally {
      this.cdr.markForCheck();
    }
  }

  /** 買家只有在最新一筆出價被拒絕後，才能再次出價 */
  canReofferFor(offer: Offer): boolean {
    return (
      !this.isOwner &&
      offer.status === 'rejected' &&
      offer.id === this.latestOffer?.id &&
      offer.buyer === this.auth.username
    );
  }

  async reoffer() {
    const latest = this.latestOffer;

    if (!this.product || !latest || !this.canReofferFor(latest)) {
      return;
    }

    const price = Number(this.product.price);
    const suggested = Math.max(1, Math.floor(price * 0.9));

    const alert = await this.alertController.create({
      header: '再次出價',
      message: `向「${this.product.title}」提出新價格（建議價 HK$ ${suggested}）`,
      inputs: [
        {
          name: 'price',
          type: 'number',
          placeholder: '輸入你的出價 (HK$)',
          min: 1,
          value: suggested,
        },
      ],
      buttons: [
        { text: '取消', role: 'cancel' },
        {
          text: '送出出價',
          handler: (data) => {
            const value = Number(data?.price);

            if (!Number.isFinite(value) || value <= 0) {
              void this.showToast('請輸入有效的出價');
              return false;
            }

            void this.submitReoffer(value);
            return true;
          },
        },
      ],
    });

    await alert.present();
    this.cdr.markForCheck();
  }

  private async submitReoffer(value: number) {
    try {
      await this.chatService.createOffer(this.conversationId, value);

      // SSE 會推送最新快照，這裡再拉一次避免連線剛好斷開時畫面沒更新
      const detail = await this.chatService.detail(this.conversationId);
      this.offers = detail.offers;

      await this.showToast(`出價 HK$ ${value} 已送出`);
    } catch (error) {
      await this.showToast(error instanceof Error ? error.message : '出價失敗');
    } finally {
      this.cdr.markForCheck();
    }
  }

  ngOnInit() {
    this.conversationId = Number(this.route.snapshot.paramMap.get('conversationId'));

    void this.init();
  }

  /** 功能：返回來源頁 — 顯式導航並取代聊天室記錄，避免歷史回退導致 Tab Bar 消失 */
  async goBack() {
    await this.router.navigateByUrl(this.returnUrl, { replaceUrl: true });
  }

  /** 只接受站內絕對路徑，避免外部跳轉與聊天室循環；無效時回首頁 */
  private get returnUrl(): string {
    const raw = this.route.snapshot.queryParamMap.get('returnUrl');

    if (!raw || !raw.startsWith('/') || raw.startsWith('//') || raw.startsWith('/chat')) {
      return '/tabs/home';
    }

    return raw;
  }

  private async init() {
    await this.loadConversation();

    if (this.auth.isLoggedIn && this.conversation) {
      this.connect();
      this.startPolling();
    }
  }

  ngOnDestroy() {
    this.chatService.disconnect();

    if (this.pollTimer) {
      clearInterval(this.pollTimer);
      this.pollTimer = undefined;
    }
  }

  /** 輪詢備援：補上 SSE 可能被代理緩衝而漏掉的訊息 */
  private startPolling() {
    if (this.pollTimer) {
      return;
    }

    this.pollTimer = setInterval(() => {
      void this.pollUpdates();
    }, 2500);
  }

  private async pollUpdates() {
    try {
      const detail = await this.chatService.detail(this.conversationId);
      let changed = false;

      for (const message of detail.messages) {
        if (!this.messages.some((item) => Number(item.id) === Number(message.id))) {
          this.messages = [...this.messages, message];
          this.userData.markRead(this.conversationId, message.id);
          changed = true;
        }
      }

      if (JSON.stringify(detail.offers) !== JSON.stringify(this.offers)) {
        this.offers = detail.offers;
        changed = true;
      }

      if (changed) {
        this.cdr.markForCheck();
        this.scrollToBottom();
      }
    } catch {
      // 後端暫時不可用時忽略，下一輪再試
    }
  }

  goToProduct() {
    if (this.product) {
      void this.router.navigate(['/product', this.product.id]);
    }
  }

  useQuickReply(text: string) {
    this.draft = text;
    this.cdr.markForCheck();
  }

  formatMessageTime(timestamp: string): string {
    const date = new Date(String(timestamp).replace(' ', 'T'));

    if (Number.isNaN(date.getTime())) {
      return String(timestamp);
    }

    const now = new Date();
    const startOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    const startOfYesterday = startOfToday - 24 * 60 * 60 * 1000;
    const time = date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

    if (date.getTime() >= startOfToday) {
      return time;
    }

    if (date.getTime() >= startOfYesterday) {
      return `昨天 ${time}`;
    }

    const pad = (value: number) => String(value).padStart(2, '0');

    return `${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${time}`;
  }

  async send() {
    const content = this.draft.trim();

    if (!content || this.isSending) {
      return;
    }

    this.isSending = true;

    try {
      const sent = await this.chatService.send(this.conversationId, content);
      this.appendOwnMessage(sent.id, content, sent.image);
      this.draft = '';
    } catch (error) {
      await this.showToast(error instanceof Error ? error.message : '發送失敗');
    } finally {
      this.isSending = false;
      this.cdr.markForCheck();
    }
  }

  isMine(message: ChatMessage): boolean {
    return message.sender === this.auth.username;
  }

  /** 選一張相片直接傳送（可連同輸入框文字一起送） */
  async onImageSelected(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;

    // 清空 value，才能重複選同一張檔案
    input.value = '';

    if (!file) {
      return;
    }

    this.isUploading = true;
    this.cdr.markForCheck();

    try {
      const content = this.draft.trim();
      const sent = await this.chatService.send(this.conversationId, content, file);
      this.appendOwnMessage(sent.id, content, sent.image);
      this.draft = '';
    } catch (error) {
      await this.showToast(error instanceof Error ? error.message : '圖片傳送失敗');
    } finally {
      this.isUploading = false;
      this.cdr.markForCheck();
    }
  }

  /** 送出成功後先本地插入訊息，不必等 SSE／輪詢才看到 */
  private appendOwnMessage(id: number, content: string, image: string) {
    if (!id || this.messages.some((item) => Number(item.id) === Number(id))) {
      return;
    }

    const now = new Date();
    const pad = (value: number) => String(value).padStart(2, '0');
    const created_at =
      `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())} ` +
      `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;

    this.messages = [
      ...this.messages,
      { id, sender: this.auth.username, content, image, created_at },
    ];

    this.userData.markRead(this.conversationId, id);
    this.cdr.markForCheck();
    this.scrollToBottom();
  }

  imageUrl(path?: string): string | undefined {
    return this.chatService.imageUrl(path);
  }

  async openImagePreview(message: ChatMessage) {
    const src = this.imageUrl(message.image);

    if (!src) {
      return;
    }

    try {
      const { width, height } = await this.loadImageSize(src);

      const PhotoSwipeModule = await import('photoswipe');
      const PhotoSwipe = PhotoSwipeModule.default;

      const pswp = new PhotoSwipe({
        dataSource: [
          {
            src,
            width,
            height,
            alt: '聊天圖片',
          },
        ],
        index: 0,
        wheelToZoom: true,
      });

      pswp.on('close', () => {
        pswp.destroy();
      });

      pswp.init();
    } catch (error) {
      console.error('Failed to open PhotoSwipe preview:', error);
    }
  }

  private loadImageSize(src: string): Promise<{ width: number; height: number }> {
    return new Promise((resolve, reject) => {
      const img = new Image();
      img.onload = () => {
        resolve({ width: img.naturalWidth, height: img.naturalHeight });
      };
      img.onerror = (err) => reject(err);
      img.src = src;
    });
  }

  private connect() {
    this.chatService.connect(this.conversationId, (event: ChatStreamEvent) => {
      if (event.type === 'offers') {
        this.offers = event.offers;
        this.cdr.markForCheck();
        return;
      }

      // SSE 重連時可能會重送，用 id 去重
      if (this.messages.some((item) => Number(item.id) === Number(event.message.id))) {
        return;
      }

      this.messages = [...this.messages, event.message];
      this.userData.markRead(this.conversationId, event.message.id);
      this.cdr.markForCheck();
      this.scrollToBottom();
    });
  }

  private async loadConversation() {
    try {
      const detail = await this.chatService.detail(this.conversationId);

      this.conversation = detail.conversation;
      this.product = this.toProduct(detail.conversation);
      this.messages = detail.messages;
      this.offers = detail.offers;

      const last = this.messages[this.messages.length - 1];
      if (last) {
        this.userData.markRead(this.conversationId, last.id);
      }
    } catch (error) {
      this.product = undefined;
      await this.showToast(error instanceof Error ? error.message : '無法開啟對話');
    } finally {
      this.cdr.markForCheck();
      this.scrollToBottom(false);
    }
  }

  /**
   * 等 Angular 完成本次渲染後再捲動。
   * 直接呼叫時新訊息還沒進 DOM，只會捲到舊內容的底部。
   */
  private scrollToBottom(animated = true) {
    setTimeout(() => {
      void this.content?.scrollToBottom(animated ? 200 : 0);
    }, 50);
  }

  /** 圖片訊息載入後高度才確定，補一次捲動避免停在圖片上方 */
  onMessageImageLoad() {
    this.scrollToBottom(false);
  }

  private toProduct(conversation: ConversationDetail): Product {
    return {
      id: conversation.product_id,
      title: conversation.title,
      price: conversation.price,
      description: conversation.description ?? '',
      image: conversation.image,
      seller: conversation.seller,
      status: conversation.status,
      category: conversation.category,
      address: conversation.address,
    };
  }

  private async showToast(message: string) {
    const toast = await this.toastController.create({
      message,
      duration: 1600,
      position: 'bottom',
    });

    await toast.present();
  }
}

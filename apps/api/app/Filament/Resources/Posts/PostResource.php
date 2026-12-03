<?php

namespace App\Filament\Resources\Posts;

use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Filament\Resources\Posts\Pages\ViewPost;
use App\Models\Post;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Read-only admin view of content posts (Module 10).
 * Staff can audit what was published where and why a target failed,
 * but posts are never edited here — no tokens, no editing.
 */
class PostResource extends Resource
{
    protected static ?string $model = Post::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-document-text';
    protected static string | UnitEnum | null $navigationGroup = 'Social & Content';
    protected static ?string $navigationLabel = 'Posts';
    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('workspace.name')->label('Workspace')->searchable()->sortable(),
                TextColumn::make('text')->label('Text')->limit(60)->searchable(),
                TextColumn::make('status')->badge()->color(
                    fn (string $state): string => match ($state) {
                        'published' => 'success',
                        'partial' => 'warning',
                        'failed' => 'danger',
                        'scheduled', 'queued', 'publishing' => 'info',
                        default => 'gray',
                    }
                ),
                TextColumn::make('targets_count')->label('Targets')->counts('targets')->sortable(),
                TextColumn::make('scheduled_at')->label('Scheduled')->dateTime()->sortable()->placeholder('—'),
                TextColumn::make('published_at')->label('Published')->dateTime()->sortable()->placeholder('—'),
                TextColumn::make('created_at')->label('Created')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'draft' => 'Draft',
                    'scheduled' => 'Scheduled',
                    'queued' => 'Queued',
                    'publishing' => 'Publishing',
                    'published' => 'Published',
                    'failed' => 'Failed',
                    'partial' => 'Partial',
                ]),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Post')
                ->description('Read-only publish audit. Tokens are never displayed.')
                ->schema([
                    TextEntry::make('workspace.name')->label('Workspace'),
                    TextEntry::make('author.name')->label('Author')->placeholder('—'),
                    TextEntry::make('text')->label('Text')->placeholder('—'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('scheduled_at')->label('Scheduled At')->dateTime()->placeholder('—'),
                    TextEntry::make('published_at')->label('Published At')->dateTime()->placeholder('—'),
                    TextEntry::make('publish_note')->label('Publish Note')->placeholder('—'),
                    TextEntry::make('error')->label('Error')->placeholder('—'),
                    TextEntry::make('media')->label('Media')
                        ->formatStateUsing(fn ($state): string => is_array($state) && $state !== []
                            ? implode("\n", array_map(fn ($item): string => (($item['kind'] ?? 'image').': '.(string) ($item['path'] ?? '')), $state))
                            : '—'),
                    TextEntry::make('targets')->label('Targets')
                        ->formatStateUsing(function ($state): string {
                            if (!is_iterable($state)) {
                                return '—';
                            }

                            $lines = [];
                            foreach ($state as $target) {
                                $lines[] = ($target->socialAccount?->provider ?? '?')
                                    .' — '.$target->status
                                    .($target->provider_post_url ? ' — '.$target->provider_post_url : '')
                                    .($target->error ? ' — '.$target->error : '');
                            }

                            return $lines !== [] ? implode("\n", $lines) : '—';
                        }),
                    TextEntry::make('created_at')->label('Created At')->dateTime(),
                ])->columns(2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'view' => ViewPost::route('/{record}'),
        ];
    }
}

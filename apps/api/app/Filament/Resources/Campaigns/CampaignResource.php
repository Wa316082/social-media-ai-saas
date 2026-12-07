<?php

namespace App\Filament\Resources\Campaigns;

use App\Filament\Resources\Campaigns\Pages\ListCampaigns;
use App\Filament\Resources\Campaigns\Pages\ViewCampaign;
use App\Models\Campaign;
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
 * Read-only admin view of campaigns (Module 11 Phase 1).
 * Staff can audit what a campaign asked for, what the job generated
 * and whether the drafts were approved — but campaigns are never
 * edited here, and no AI text is re-generated from the panel.
 */
class CampaignResource extends Resource
{
    protected static ?string $model = Campaign::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-squares-2x2';
    protected static string | UnitEnum | null $navigationGroup = 'Social & Content';
    protected static ?string $navigationLabel = 'Campaigns';
    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('workspace.name')->label('Workspace')->searchable()->sortable(),
                TextColumn::make('subject')->label('Subject')->limit(60)->searchable(),
                TextColumn::make('status')->badge()->color(
                    fn (string $state): string => match ($state) {
                        'ready', 'active' => 'success',
                        'awaiting_approval' => 'warning',
                        'generating' => 'info',
                        'completed' => 'info',
                        default => 'gray',
                    }
                ),
                TextColumn::make('total_posts')->label('Posts')->sortable()->placeholder('∞'),
                TextColumn::make('interval_hours')->label('Every (h)')->sortable(),
                TextColumn::make('next_run_at')->label('Next post')->dateTime()->sortable()->placeholder('—'),
                TextColumn::make('posts_count')->label('Generated')->counts('posts')->sortable(),
                TextColumn::make('last_error')->label('Last Error')->limit(60)->placeholder('—'),
                TextColumn::make('created_at')->label('Created')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'draft' => 'Draft',
                    'generating' => 'Generating',
                    'awaiting_approval' => 'Awaiting Approval',
                    'ready' => 'Ready',
                    'active' => 'Active (auto)',
                    'completed' => 'Completed',
                    'stopped' => 'Stopped',
                ]),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Campaign')
                ->description('Read-only campaign audit. Drafts are approved by the customer, never here.')
                ->schema([
                    TextEntry::make('workspace.name')->label('Workspace'),
                    TextEntry::make('subject')->label('Subject'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('total_posts')->label('Posts Requested')->placeholder('∞ (unlimited)'),
                    TextEntry::make('interval_hours')->label('Interval (hours)'),
                    TextEntry::make('next_run_at')->label('Next auto post')->dateTime()->placeholder('—'),
                    TextEntry::make('posts_count')->label('Posts Generated')->state(
                        fn (Campaign $record): int => $record->posts()->count()
                    ),
                    TextEntry::make('last_error')->label('Last Error')->placeholder('—'),
                    TextEntry::make('posts')->label('Posts')
                        ->formatStateUsing(function ($state): string {
                            if (!is_iterable($state)) {
                                return '—';
                            }

                            $lines = [];
                            foreach ($state as $post) {
                                $lines[] = '#'.$post->getKey().' — '.$post->status
                                    .($post->approved_at ? ' — approved' : ' — pending')
                                    .($post->text ? ' — '.mb_substr((string) $post->text, 0, 80) : '');
                            }

                            return $lines !== [] ? implode("\n", $lines) : '—';
                        }),
                    TextEntry::make('created_at')->label('Created At')->dateTime(),
                    TextEntry::make('updated_at')->label('Updated At')->dateTime(),
                ])->columns(2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCampaigns::route('/'),
            'view' => ViewCampaign::route('/{record}'),
        ];
    }
}

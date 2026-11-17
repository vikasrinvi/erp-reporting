<div class="table-container">
                    <table class="table table-hover report-table">
                        <thead>
                            <tr>
                                <th>Item Code</th>
                                <th>Item Name</th>

                                @foreach($months as $month)
                                    <th>Dispatch {{ $month['label'] }} JH</th>
                                    <!-- <th>Dispatch {{ $month['label'] }} BPJH</th> -->
                                @endforeach

                                <th>TOTAL_JH</th>
                                <th>Stock JH</th>
                                <th>REQUIRED_JH</th>
                                @foreach($months as $month)
                                    <!-- <th>Dispatch {{ $month['label'] }} JH</th> -->
                                    <th>Dispatch {{ $month['label'] }} BPJH</th>
                                @endforeach

                                <th>TOTAL_BPJH</th>
                                <th>Stock BPJH</th>
                                <th>REQUIRED_BPJH</th>

                                <th>TOTAL_DIS</th>
                                <th>TOTAL_REQUIRED</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($rows as $row)
                                <tr>
                                    <td class="fw-bold text-primary">{{ $row['item_code'] }}</td>
                                    <td>{{ $row['item_name'] }}</td>

                                    @foreach($months as $month)
                                        @php
                                            $key = str_replace('-', '_', $month['key']);
                                        @endphp
                                        <td>{{ number_format($row['dispatch_' . $key . '_jh'] ?? 0, 3) }}</td>
                                        <!-- <td>{{ number_format($row['dispatch_' . $key . '_bp'] ?? 0, 3) }}</td> -->
                                    @endforeach

                                    <td>{{ number_format($row['total_jh'], 3) }}</td>

                                    <td>
                                        <form class="stock-form" method="POST" action="{{ route('dispatch-requirement.stock.save') }}">
                                            @csrf
                                            <input type="hidden" name="item_code" value="{{ $row['item_code'] }}">
                                            <input type="hidden" name="from_date" value="{{ $from }}">
                                            <input type="hidden" name="to_date" value="{{ $to }}">

                                            <input class="stock-input" type="number" step="0.001" min="0" name="stock_jh"
                                                   value="{{ old('item_code') == $row['item_code'] ? old('stock_jh') : number_format($row['stock_jh'], 3, '.', '') }}" required>
                                            <button class="save-btn" type="submit">Save</button>
                                        </form>
                                    </td>

                                    <td>{{ number_format($row['required_jh'], 3) }}</td>
                                    @foreach($months as $month)
                                        @php
                                            $key = str_replace('-', '_', $month['key']);
                                        @endphp
                                        <!-- <td>{{ number_format($row['dispatch_' . $key . '_jh'] ?? 0, 3) }}</td> -->
                                        <td>{{ number_format($row['dispatch_' . $key . '_bp'] ?? 0, 3) }}</td>
                                    @endforeach
                                    <td>{{ number_format($row['total_bp'], 3) }}</td>

                                    <td>
                                        <form class="stock-form" method="POST" action="{{ route('dispatch-requirement.stock.save') }}">
                                            @csrf
                                            <input type="hidden" name="item_code" value="{{ $row['item_code'] }}">
                                            <input type="hidden" name="from_date" value="{{ $from }}">
                                            <input type="hidden" name="to_date" value="{{ $to }}">

                                            <input class="stock-input" type="number" step="0.001" min="0" name="stock_bp"
                                                   value="{{ old('item_code') == $row['item_code'] ? old('stock_bp') : number_format($row['stock_bp'], 3, '.', '') }}" required>
                                            <input type="hidden" name="stock_jh" value="{{ number_format($row['stock_jh'], 3, '.', '') }}">
                                            <button class="save-btn" type="submit">Save</button>
                                        </form>
                                    </td>

                                    <td>{{ number_format($row['required_bp'], 3) }}</td>
                                    <td>{{ number_format($row['total_dis'], 3) }}</td>
                                    <td class="fw-bold text-success">{{ number_format($row['total_required'], 3) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ 10 + (count($months) * 2) }}" class="text-center py-4 text-muted small">
                                        <i class="bi bi-inbox fs-4 d-block mb-1"></i>
                                        No items found for the selected criteria.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>